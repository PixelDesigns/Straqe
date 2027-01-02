<?php

declare(strict_types=1);

namespace App\Forms;

use App\Content\Embeds\EmbedResult;
use App\Content\Locales;
use App\Core\Money\Price;
use App\Core\Payments\Gateways;
use App\Core\System\Value;
use App\Forms\Logic\FormLogic;
use App\Forms\Models\Form;

/**
 * The HTML of a form on the public page (MENUS-FORMS.md 4.): plain fields
 * with standard classes, the hidden spam traps, and a small script that
 * sends without leaving the page when the browser can. Without the script
 * the form still works: the page answers the POST itself.
 */
final readonly class FormMarkup
{
    public function __construct(private Captcha $captcha, private FormPayments $payments, private Gateways $gateways, private Locales $locales) {}

    /** Sends with fetch, shows the answer in place; any trouble falls back to the plain send. The captcha service's script is fetched at the first touch of the form, not with the page. */
    private const string SCRIPT = <<<'JS'
        <script>(function(f){var t=Date.now(),v=f.querySelector('[data-recaptcha-v3]'),c=f.querySelector('[data-cms-captcha]');function captcha(done){if(!c){if(done)done();return}var src=c.getAttribute('data-cms-captcha'),s=document.querySelector('script[src="'+src+'"]');if(s){if(!done)return;if(s.dataset.ready)done();else{s.addEventListener('load',done);s.addEventListener('error',done)}return}s=document.createElement('script');s.src=src;s.async=true;s.addEventListener('load',function(){s.dataset.ready='1';if(done)done()});s.addEventListener('error',function(){if(done)done()});document.head.appendChild(s)}['focusin','pointerdown'].forEach(function(n){f.addEventListener(n,function(){captcha()},{once:true})});function reset(){if(window.turnstile)turnstile.reset();if(window.hcaptcha)hcaptcha.reset();if(window.grecaptcha&&grecaptcha.reset&&!v)grecaptcha.reset()}function send(){var b=f.querySelector('.b-form-submit'),s=f.querySelector('.b-form-status');b.disabled=true;fetch(f.action,{method:'POST',body:new FormData(f),headers:{Accept:'application/json'}}).then(function(r){return r.json()}).then(function(d){b.disabled=false;f.querySelectorAll('.b-form-error').forEach(function(p){p.hidden=true;p.textContent=''});f.querySelectorAll('[aria-invalid]').forEach(function(i){i.removeAttribute('aria-invalid')});if(d.ok&&window.cmsEvents)cmsEvents.push({name:'lead',form:f.getAttribute('data-name')||''});if(d.ok)f.dispatchEvent(new CustomEvent('cms:sent',{bubbles:true,detail:d}));if(d.redirect){setTimeout(function(){location.href=d.redirect},window.cmsConsent&&window.cmsEvents?300:0);return}if(d.ok){var m=document.createElement('div');m.className='b-form-success';m.setAttribute('role','status');m.tabIndex=-1;m.textContent=d.message;f.replaceWith(m);m.focus();return}reset();var first=null;Object.keys(d.errors||{}).forEach(function(k){var p=f.querySelector('[data-error="'+k+'"]'),i=f.querySelector('[name="f['+k+']"],[name="f['+k+'][]"],[name="f['+k+'][last]"]');if(p){p.textContent=d.errors[k];p.hidden=false}if(i){i.setAttribute('aria-invalid','true');first=first||i}});s.textContent=d.message||'';if(first)first.focus()}).catch(function(){b.disabled=false;f.submit()})}f.addEventListener('submit',function(e){f.elements._elapsed.value=String(Date.now()-t);if(!window.fetch||!window.FormData)return;e.preventDefault();if(v){captcha(function(){if(window.grecaptcha){grecaptcha.ready(function(){grecaptcha.execute(v.dataset.recaptchaV3,{action:'submit'}).then(function(k){v.value=k;send()})})}else{send()}})}else{send()}})})(document.currentScript.previousElementSibling);</script>
        JS;

    /** @param  string  $action  where it is sent: the page's public address ('' for the page in the browser) */
    public function render(Form $form, ?EmbedResult $state = null, string $action = ''): string
    {
        $settings = FormDefinition::settings($form->settings);

        if ($state !== null && $state->ok) {
            return '<div class="b-form-success" role="status" data-cms-done>'.self::paragraphs($state->message !== '' ? $state->message : $settings['success']).'</div>';
        }

        $errors = $state->errors ?? [];
        $old = $state->old ?? [];
        $files = in_array('file', array_column($form->fields, 'type'), true);
        $types = array_column($form->fields, 'type');
        $steps = in_array('step', $types, true);
        // Conditions, calculations or steps (M13.4) bring the small logic script.
        $smart = $steps || in_array('calculation', $types, true) || array_filter($form->fields, fn (array $field): bool => isset($field['conditions'])) !== [];
        $texts = $steps ? ' data-texts="'.self::e((string) json_encode(['next' => __('forms.public.next'), 'back' => __('forms.public.back'), 'step' => __('forms.public.step')], JSON_UNESCAPED_UNICODE)).'"' : '';
        $html = '<form class="b-form-body" method="post" action="'.self::e($action).'"'.($files ? ' enctype="multipart/form-data"' : '').' data-form="'.self::e($form->id).'" data-name="'.self::e($form->name).'" data-cms-lead'.$texts.'>'
            .'<input type="hidden" name="_embed" value="form:'.self::e($form->id).'">'
            .'<input type="hidden" name="_elapsed" value="">'
            // A field people never see: a robot fills it in.
            .'<div class="b-form-hp" aria-hidden="true"><label>'.self::e((string) __('forms.public.trap')).'<input type="text" name="_website" tabindex="-1" autocomplete="off"></label></div>'
            .'<div class="b-form-fields">';

        // Steps (M13.4): each "step" field starts a page; without the script they are one after the other.
        $open = $steps && $types[0] !== 'step';
        $html .= $open ? '<div class="b-form-step" data-title="">' : '';

        foreach ($form->fields as $field) {
            if ($field['type'] === 'step') {
                $title = Value::string($field['label']);
                $html .= ($open ? '</div>' : '').'<div class="b-form-step" data-title="'.self::e($title).'">'
                    .($title !== '' ? '<p class="b-form-step-title">'.self::e($title).'</p>' : '');
                $open = true;

                continue;
            }

            $html .= $this->field($form->id, $field, $errors[Value::string($field['key'])] ?? null, $old[Value::string($field['key'])] ?? null);
        }

        $html .= $open ? '</div>' : '';
        $summary = $errors === [] ? '' : self::e($state->message ?? '');

        return $html.'</div>'.($settings['payment']['enabled'] ? $this->payment($settings['payment']) : '').($settings['captcha'] ? $this->captcha->markup() : '').'<p class="b-form-status" role="status">'.$summary.'</p>'
            .'<button class="b-form-submit" type="submit">'.self::e($settings['submit']).'</button></form>'.self::SCRIPT
            .($smart ? '<script>'.self::logic().'CmsFormLogic.attach(document.querySelector(\'form[data-form="'.self::e($form->id).'"]\'));</script>' : '');
    }

    /**
     * How it is paid, and what the providers want to be told before (D-148).
     *
     * @param  array{enabled: bool, currency: string, gateways: list<string>, amount: string, field: string, title: string}  $payment
     */
    private function payment(array $payment): string
    {
        $gateways = $this->payments->gateways($payment);

        if ($gateways === []) {
            return '<p class="b-form-pay b-form-status" role="status">'.self::e((string) __('forms.public.pay_off')).'</p>';
        }

        $due = $payment['field'] === '' ? '<p class="b-form-pay-total">'.self::e((string) __('payments_public.due', ['total' => Price::format(Price::parse($payment['amount']) ?? 0, $payment['currency'], $this->locales->current())])).'</p>' : '';
        $choices = '';

        foreach ($gateways as $index => $key) {
            $choices .= '<label class="b-form-choice"><input type="radio" name="_pay" value="'.$key.'" required'.($index === 0 ? ' checked' : '').'> '.self::e((string) __("payments_public.gateways.{$key}")).'</label>';
        }

        $notes = array_map(fn (string $key): string => $this->gateways->statement($key, (string) __("payments_public.data.{$key}")), $gateways);

        if (array_any($gateways, fn (string $key): bool => $this->gateways->get($key)?->isTest() === true)) {
            array_unshift($notes, (string) __('payments_public.test'));
        }

        return '<div class="b-form-pay">'.$due
            .(count($gateways) > 1 ? '<fieldset class="b-form-field"><legend class="b-form-label">'.self::e((string) __('payments_public.method')).'</legend>'.$choices.'</fieldset>' : '')
            .(in_array('simplepay', $gateways, true) ? Gateways::simplePayLogo($this->locales->current()) : '')
            .'<div class="b-form-help">'.implode('', array_map(self::paragraphs(...), $notes)).'</div></div>';
    }

    /** The logic of smart forms (resources/forms/logic.cjs), put inline: no file to load. */
    private static function logic(): string
    {
        static $script = null;

        $script ??= (string) file_get_contents(resource_path('forms/logic.cjs'));

        return Value::string($script);
    }

    /**
     * The wrapper of a field says which it is, and when it shows (M13.4).
     *
     * @param  array<string, mixed>  $field
     */
    private static function marked(string $html, array $field): string
    {
        $attributes = ' data-key="'.self::e(Value::string($field['key'])).'"'
            .(isset($field['conditions']) ? ' data-show="'.self::e((string) json_encode($field['conditions'], JSON_UNESCAPED_UNICODE)).'"' : '');

        return (string) preg_replace('/^<(div|fieldset)\b/', '<$1'.$attributes, $html, 1);
    }

    /** @param  array<string, mixed>  $field */
    private function field(string $formId, array $field, ?string $error, mixed $old): string
    {
        return $field['type'] === 'hidden' ? $this->control($formId, $field, $error, $old) : self::marked($this->control($formId, $field, $error, $old), $field);
    }

    /** @param  array<string, mixed>  $field */
    private function control(string $formId, array $field, ?string $error, mixed $old): string
    {
        $type = Value::string($field['type']);
        $key = Value::string($field['key']);
        $id = 'f-'.$formId.'-'.$key;
        $name = 'f['.$key.']';
        $value = is_string($old) ? $old : Value::string($field['default'] ?? '');

        if ($type === 'hidden') {
            return '<input type="hidden" name="'.$name.'" value="'.self::e($value).'">';
        }

        if ($type === 'calculation') {
            // Worked out on the page as the answers change, and again on the server.
            return '<div class="b-form-field b-form-calc b-form-w-'.Value::string($field['width']).'"><p class="b-form-label" id="'.$id.'-label">'.self::e(Value::string($field['label'])).'</p>'
                .'<output class="b-form-output" aria-labelledby="'.$id.'-label" aria-live="polite" data-formula="'.self::e(Value::string($field['formula'] ?? '')).'" data-decimals="'.Value::int($field['decimals'] ?? 0).'"'
                .' data-prefix="'.self::e(Value::string($field['prefix'] ?? '')).'" data-suffix="'.self::e(Value::string($field['suffix'] ?? '')).'">–</output>'
                .(isset($field['help']) ? '<p class="b-form-help">'.self::e(Value::string($field['help'])).'</p>' : '').'</div>';
        }

        if ($type === 'content') {
            return '<div class="b-form-field b-form-content b-form-w-'.Value::string($field['width']).'">'
                .($field['label'] !== '' ? '<p class="b-form-label">'.self::e(Value::string($field['label'])).'</p>' : '')
                .self::paragraphs(Value::string($field['text'] ?? '')).'</div>';
        }

        $required = $field['required'] === true;
        $described = trim((isset($field['help']) || $type === 'file' ? $id.'-help ' : '').$id.'-error');
        $common = ' id="'.$id.'" aria-describedby="'.$described.'"'.($required ? ' required' : '').($error !== null ? ' aria-invalid="true"' : '');
        $placeholder = isset($field['placeholder']) ? ' placeholder="'.self::e(Value::string($field['placeholder'])).'"' : '';
        $star = $required ? '<span class="b-form-required" aria-hidden="true">*</span>' : '';
        $label = '<label class="b-form-label" for="'.$id.'">'.self::e(Value::string($field['label'])).$star.'</label>';
        /** @var list<string> $options */
        $options = $field['options'] ?? [];

        $control = match ($type) {
            'textarea' => '<textarea class="b-form-input" name="'.$name.'" rows="5"'.$common.$placeholder.self::length($field).'>'.self::e($value).'</textarea>',
            'select' => '<select class="b-form-input" name="'.$name.'"'.$common.'><option value="">'.self::e(Value::string($field['placeholder'] ?? __('forms.public.choose'))).'</option>'
                .implode('', array_map(fn (string $option): string => '<option'.($option === $value ? ' selected' : '').' data-value="'.self::number($option, $field).'">'.self::e($option).'</option>', $options)).'</select>',
            'name' => '<input class="b-form-input" type="text" name="'.$name.'" value="'.self::e($value).'"'.$common.$placeholder.' autocomplete="name" maxlength="200">',
            'file' => '<input class="b-form-input b-form-file" type="file" name="'.$name.'" accept="'.self::e(implode(',', array_map(fn (string $extension): string => '.'.$extension, FormDefinition::extensionsOf($field)))).'"'.$common.'>',
            'radio', 'checkboxes' => null,
            'checkbox', 'newsletter' => null,
            default => '<input class="b-form-input" type="'.self::inputType($type).'" name="'.$name.'" value="'.self::e($value).'"'.$common.$placeholder.self::length($field)
                .($type === 'email' ? ' autocomplete="email"' : '').($type === 'tel' ? ' autocomplete="tel"' : '').(isset($field['autocomplete']) ? ' autocomplete="'.self::e(Value::string($field['autocomplete'])).'"' : '').'>',
        };

        if ($type === 'radio' || $type === 'checkboxes') {
            $chosen = is_array($old) ? Value::strings($old) : [$value];
            $inputType = $type === 'radio' ? 'radio' : 'checkbox';
            $inputName = $type === 'radio' ? $name : $name.'[]';
            $items = '';

            foreach ($options as $index => $option) {
                $items .= '<label class="b-form-choice"><input type="'.$inputType.'" name="'.$inputName.'" value="'.self::e($option).'" data-value="'.self::number($option, $field).'"'
                    .(in_array($option, $chosen, true) ? ' checked' : '').($index === 0 ? ' id="'.$id.'"' : '').($required && $type === 'radio' ? ' required' : '').'> '.self::e($option).'</label>';
            }

            return '<fieldset class="b-form-field b-form-w-'.Value::string($field['width']).($error !== null ? ' has-error' : '').'" aria-describedby="'.$described.'"'.($error !== null ? ' aria-invalid="true"' : '').'>'
                // "required" works on a single input, not on a group of boxes: here it is told in words.
                .'<legend class="b-form-label">'.self::e(Value::string($field['label'])).$star.($required && $type === 'checkboxes' ? '<span class="b-form-sr"> ('.self::e((string) __('public.required')).')</span>' : '').'</legend>'.$items.self::notes($field, $id, $key, $error).'</fieldset>';
        }

        if ($type === 'name' && ($field['split'] ?? true) === true) {
            $parts = is_array($old) ? $old : [];
            $part = fn (string $which, string $autocomplete, string $partId): string => '<label class="b-form-sublabel"><span>'.self::e((string) __('forms.public.'.$which.'_name')).'</span>'
                .'<input class="b-form-input" type="text" name="'.$name.'['.$which.']" value="'.self::e(is_string($parts[$which] ?? null) ? $parts[$which] : '').'" id="'.$partId.'" autocomplete="'.$autocomplete.'" maxlength="100"'
                .' aria-describedby="'.$described.'"'.($required ? ' required' : '').($error !== null ? ' aria-invalid="true"' : '').'></label>';

            return '<fieldset class="b-form-field b-form-name b-form-w-'.Value::string($field['width']).($error !== null ? ' has-error' : '').'">'
                .'<legend class="b-form-label">'.self::e(Value::string($field['label'])).$star.'</legend>'
                .'<div class="b-form-name-parts">'.$part('last', 'family-name', $id).$part('first', 'given-name', $id.'-first').'</div>'
                .self::notes($field, $id, $key, $error).'</fieldset>';
        }

        if ($type === 'checkbox' || $type === 'newsletter') {
            $link = isset($field['link']) && is_array($field['link']) ? ' <a href="'.self::e(Value::string($field['link']['url'])).'" target="_blank" rel="noopener">'.self::e(Value::string($field['link']['text'])).'</a>' : '';

            return '<div class="b-form-field b-form-consent b-form-w-'.Value::string($field['width']).($error !== null ? ' has-error' : '').'">'
                .'<label class="b-form-choice"><input type="checkbox" name="'.$name.'" value="1"'.($type === 'checkbox' ? ' data-value="'.self::e((string) Value::float($field['value'] ?? 0)).'"' : '').($old !== null && $old !== '' ? ' checked' : '').$common.'> '.self::e(Value::string($field['label'])).$link.$star.'</label>'
                .self::notes($field, $id, $key, $error).'</div>';
        }

        return '<div class="b-form-field b-form-w-'.Value::string($field['width']).($error !== null ? ' has-error' : '').'">'.$label.$control.self::notes($field, $id, $key, $error).'</div>';
    }

    /** @param  array<string, mixed>  $field */
    private static function notes(array $field, string $id, string $key, ?string $error): string
    {
        // A file field always tells what it takes: "PDF, DOCX · legfeljebb 10 MB".
        $help = $field['type'] === 'file'
            ? trim(Value::string($field['help'] ?? '').' '.__('forms.public.file_limits', ['types' => strtoupper(implode(', ', Value::strings($field['accept']))), 'size' => self::maxMegabytes($field)]))
            : ($field['help'] ?? null);

        return (is_string($help) && $help !== '' ? '<p class="b-form-help" id="'.$id.'-help">'.self::e($help).'</p>' : '')
            .'<p class="b-form-error" id="'.$id.'-error" data-error="'.self::e($key).'"'.($error === null ? ' hidden>' : '>'.self::e($error)).'</p>';
    }

    /** @param  array<string, mixed>  $field */
    private static function length(array $field): string
    {
        if ($field['type'] === 'number') {
            return (isset($field['min']) ? ' min="'.Value::string($field['min']).'"' : '').(isset($field['max']) ? ' max="'.Value::string($field['max']).'"' : '');
        }

        return isset($field['max']) ? ' maxlength="'.Value::int($field['max']).'"' : '';
    }

    /**
     * What the field allows, or less when the host takes less.
     *
     * @param  array<string, mixed>  $field
     */
    public static function maxMegabytes(array $field): int
    {
        $host = min(ini_parse_quantity((string) ini_get('upload_max_filesize')), ini_parse_quantity((string) ini_get('post_max_size')));

        return max(1, min(Value::int($field['max_mb'] ?? 10), $host > 0 ? intdiv($host, 1024 * 1024) : PHP_INT_MAX));
    }

    /** @param  array<string, mixed>  $field */
    private static function number(string $option, array $field): string
    {
        /** @var array<string, float> $values */
        $values = $field['values'] ?? [];

        return self::e((string) FormLogic::optionValue($option, $values));
    }

    private static function inputType(string $type): string
    {
        return in_array($type, ['email', 'tel', 'number', 'date'], true) ? $type : 'text';
    }

    private static function paragraphs(string $text): string
    {
        $blocks = array_filter(array_map(trim(...), preg_split('/\n{2,}/', $text) ?: []));

        return implode('', array_map(fn (string $block): string => '<p>'.nl2br(self::e($block), false).'</p>', $blocks));
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
