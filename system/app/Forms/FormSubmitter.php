<?php

declare(strict_types=1);

namespace App\Forms;

use App\Content\Embeds\EmbedResult;
use App\Content\Locales;
use App\Core\Http\ClientIp;
use App\Core\Leads\LeadSources;
use App\Core\System\Value;
use App\Forms\Jobs\SubscribeToNewsletter;
use App\Forms\Logic\FormLogic;
use App\Forms\Models\Form;
use App\Forms\Models\Submission;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * A visitor's send: the built-in spam traps first, then the rules of the
 * fields, then it is kept (D-081, D-082). A robot gets the same "thank you"
 * as a person, so it learns nothing; nothing of it is kept.
 */
final readonly class FormSubmitter
{
    public function __construct(private FormFiles $files, private SubmissionLetters $letters, private FormPayments $payments, private Captcha $captcha, private Locales $locales, private LeadSources $leads) {}

    /** Faster than this from opening the page to sending, only a robot is (the script measures it). */
    public const int MIN_MILLISECONDS = 3000;

    /** Sends of one form from one address in a minute. */
    public const int PER_MINUTE = 5;

    /** More links than this in the answers looks like spam. */
    public const int MAX_LINKS = 3;

    public function submit(Form $form, Request $request): EmbedResult
    {
        $settings = FormDefinition::settings($form->settings);
        $thanks = new EmbedResult(true, $settings['success'], $settings['redirect'] === '' ? null : $settings['redirect']);
        $key = 'form:'.$form->id.'|'.ClientIp::key($request);

        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            return new EmbedResult(false, (string) __('forms.public.too_many'), status: 429, old: $this->old($request));
        }

        RateLimiter::hit($key, 60);

        if ($this->looksLikeSpam($request)) {
            return $thanks;
        }

        // A person can try again: they get told, unlike a robot caught by a trap.
        if ($settings['captcha'] && ! $this->captcha->passes($request)) {
            return new EmbedResult(false, (string) __('forms.public.captcha'), old: $this->old($request), status: 422);
        }

        // A field its conditions hide is neither checked nor kept (M13.4).
        $given = FormLogic::answers($form->fields, (array) $request->input('f', []));
        $visible = FormLogic::visible($form->fields, $given);
        $checks = FormDefinition::rules($form->fields, $visible);
        $validator = Validator::make(['f' => [...(array) $request->input('f', []), ...(array) $request->file('f', [])]], $checks['rules'], [], $checks['attributes']);
        // A file whose content does not match its name.
        $validator->after(function (ValidatorInstance $validator) use ($form, $request): void {
            // A stranger's files may not fill the host.
            if ($request->hasFile('f') && $validator->errors()->isEmpty() && ! FormFiles::hasRoom($request)) {
                $validator->errors()->add('f.'.array_key_first((array) $request->file('f')), __('forms.public.no_room'));
            }

            foreach ($form->fields as $field) {
                $file = $request->file('f.'.Value::string($field['key']));

                if ($field['type'] === 'file' && $file instanceof UploadedFile && ! $validator->errors()->has('f.'.Value::string($field['key'])) && ! FormFiles::check($file)) {
                    $validator->errors()->add('f.'.Value::string($field['key']), __('forms.public.file_content', ['attribute' => Value::string($field['label'])]));
                }
            }
        });

        if ($validator->fails()) {
            $errors = [];

            foreach ($validator->errors()->messages() as $name => $messages) {
                $field = explode('.', $name)[1] ?? '';
                $errors[$field] ??= $messages[0];
            }

            return new EmbedResult(false, (string) __('forms.public.invalid'), errors: $errors, old: $this->old($request), status: 422);
        }

        if ($this->tooManyLinks($request)) {
            return $thanks;
        }

        $numbers = FormLogic::numbers($form->fields, $given, $visible);
        $pay = $settings['payment'];
        $amount = $pay['enabled'] ? FormPayments::amount($pay, $numbers) : 0;
        $gateway = $amount > 0 ? $this->gateway($request, $pay) : null;

        if ($amount > 0 && $gateway === null) {
            return new EmbedResult(false, (string) __($this->payments->gateways($pay) === [] ? 'forms.public.pay_off' : 'forms.public.pay_choose'), old: $this->old($request), status: 422);
        }

        $answers = $this->answers($form, $request, $visible, $numbers);
        $submission = DB::transaction(function () use ($form, $request, $answers): Submission {
            $submission = Submission::query()->create([
                'form_id' => $form->id,
                'data' => $answers,
                'search' => mb_substr(implode(' ', array_map(fn (array $answer): string => is_array($answer['value']) ? implode(' ', $answer['value']) : $answer['value'], $answers)), 0, 60000),
                'page' => mb_substr('/'.trim($request->path(), '/'), 0, 1000),
                'locale' => $this->locales->current(),
            ]);

            foreach ($form->fields as $field) {
                $file = $request->file('f.'.Value::string($field['key']));

                if ($field['type'] === 'file' && $file instanceof UploadedFile) {
                    $this->files->store($submission, Value::string($field['key']), $file);
                }
            }

            return $submission;
        });

        // Where the visitor came from, if they let the browser keep it (D-123).
        $this->leads->record($request, 'form', $submission->id, ...($gateway === null ? [] : [$amount, $pay['currency']]));
        $this->subscribe($form, $submission, $settings['newsletter']);

        // The letters go when it is paid (D-148).
        if ($gateway !== null) {
            $this->payments->owe($submission, $gateway, $amount, $pay['currency']);

            return new EmbedResult(true, $settings['success'], $this->payments->start($submission));
        }

        $this->letters->send($submission);

        return $thanks;
    }

    /**
     * How the visitor pays: the one chosen, or the only one.
     *
     * @param  array{enabled: bool, currency: string, gateways: list<string>, amount: string, field: string, title: string}  $pay
     */
    private function gateway(Request $request, array $pay): ?string
    {
        $gateways = $this->payments->gateways($pay);

        return match (true) {
            count($gateways) === 1 => $gateways[0],
            in_array($request->input('_pay'), $gateways, true) => $request->string('_pay')->toString(),
            default => null,
        };
    }

    private function looksLikeSpam(Request $request): bool
    {
        $elapsed = $request->input('_elapsed');

        // Without the script nothing is measured: a person with no JavaScript still gets through.
        return $request->input('_website', '') !== '' && $request->input('_website') !== null
            || (is_numeric($elapsed) && (int) $elapsed < self::MIN_MILLISECONDS);
    }

    private function tooManyLinks(Request $request): bool
    {
        $text = '';
        $given = (array) $request->input('f', []);
        // The parts of a name and the ticked choices too.
        array_walk_recursive($given, function (mixed $value) use (&$text): void {
            $text .= ' '.(is_string($value) ? $value : '');
        });

        return preg_match_all('~https?://|www\.~i', $text) > self::MAX_LINKS;
    }

    /**
     * @param  array<string, bool>  $visible
     * @param  array<string, float>  $numbers  the calculated fields' results among them
     * @return list<array{key: string, label: string, type: string, value: string|list<string>}>
     */
    private function answers(Form $form, Request $request, array $visible, array $numbers): array
    {
        $answers = [];

        foreach ($form->fields as $field) {
            if (in_array($field['type'], ['content', 'step'], true) || ! ($visible[Value::string($field['key'])] ?? true)) {
                continue;
            }

            if ($field['type'] === 'calculation') {
                $answers[] = [
                    'key' => Value::string($field['key']),
                    'label' => Value::string($field['label']),
                    'type' => 'calculation',
                    'value' => FormLogic::format($numbers[Value::string($field['key'])] ?? 0.0, Value::int($field['decimals'] ?? 0), Value::string($field['prefix'] ?? ''), Value::string($field['suffix'] ?? ''), $this->locales->current()),
                ];

                continue;
            }

            $value = $request->input('f.'.Value::string($field['key']));

            if ($field['type'] === 'name') {
                $answers[] = self::name($field, $value);

                continue;
            }

            $answers[] = [
                'key' => Value::string($field['key']),
                'label' => Value::string($field['label']),
                'type' => Value::string($field['type']),
                'value' => match (true) {
                    $field['type'] === 'file' => $value === null && ($upload = $request->file('f.'.Value::string($field['key']))) instanceof UploadedFile ? self::fileName($upload) : '',
                    $field['type'] === 'checkboxes' => array_values(array_map(strval(...), array_filter((array) $value, is_string(...)))),
                    in_array($field['type'], ['checkbox', 'newsletter'], true) => $value !== null && $value !== '' ? (string) __('forms.public.yes') : '',
                    default => is_scalar($value) ? trim((string) $value) : '',
                },
            ];
        }

        return $answers;
    }

    /**
     * Only who asked for it (GDPR): with a newsletter field if it is ticked,
     * without one only when the form is marked as a sign-up form.
     *
     * @param  array{provider: string, list: string, signup: bool, double_optin: bool, tags: list<string>, template: string}  $newsletter
     */
    private function subscribe(Form $form, Submission $submission, array $newsletter): void
    {
        if ($newsletter['provider'] === '' || $newsletter['list'] === '') {
            return;
        }

        $field = collect($submission->data)->firstWhere('type', 'newsletter');

        if ($field === null ? ! $newsletter['signup'] : $field['value'] === '') {
            return;
        }

        $submission->forceFill(['newsletter' => 'pending'])->save();
        SubscribeToNewsletter::dispatch($submission->id);
    }

    /**
     * "Kiss Anna", with the two parts kept apart for the newsletter services.
     * One box: the first word is the family name, as in Hungarian.
     *
     * @param  array<string, mixed>  $field
     * @return array{key: string, label: string, type: string, value: string, parts: array{last: string, first: string}}
     */
    private static function name(array $field, mixed $value): array
    {
        if (is_array($value)) {
            $last = is_string($value['last'] ?? null) ? trim($value['last']) : '';
            $first = is_string($value['first'] ?? null) ? trim($value['first']) : '';
        } else {
            $words = preg_split('/\s+/', is_string($value) ? trim($value) : '', 2) ?: [];
            [$last, $first] = [$words[0] ?? '', $words[1] ?? ''];
        }

        return [
            'key' => Value::string($field['key']),
            'label' => Value::string($field['label']),
            'type' => 'name',
            'value' => trim($last.' '.$first),
            'parts' => ['last' => $last, 'first' => $first],
        ];
    }

    private static function fileName(UploadedFile $file): string
    {
        return mb_substr(basename($file->getClientOriginalName()), 0, 255);
    }

    /** @return array<string, mixed> */
    private function old(Request $request): array
    {
        return array_filter(Value::map($request->input('f')), fn (mixed $value): bool => is_string($value) || is_array($value));
    }
}
