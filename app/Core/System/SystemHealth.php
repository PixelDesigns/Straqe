<?php

declare(strict_types=1);

namespace App\Core\System;

use App\Core\Settings\RuntimeConfiguration;
use App\Core\Settings\Settings;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

final class SystemHealth
{
    /** @var list<Closure(): Check> */
    private array $extensions = [];

    public function __construct(
        private readonly ServerRequirements $requirements,
        private readonly Cron $cron,
        private readonly Settings $settings,
        private readonly RuntimeConfiguration $configuration,
    ) {}

    /** Lets the other domains add their own check. @param Closure(): Check $check */
    public function extend(Closure $check): void
    {
        $this->extensions[] = $check;
    }

    /** @return list<Check> */
    public function checks(): array
    {
        return [
            ...array_map(fn (Closure $check): Check => $check(), $this->extensions),
            $this->cronCheck(),
            $this->failedJobs(),
            $this->pendingJobs(),
            $this->mail(),
            $this->https(),
            $this->debug(),
            $this->exposed(),
            ...$this->proxy(),
            ...$this->requirements->checks(),
            $this->requirements->database(),
            $this->disk(),
        ];
    }

    public function problemCount(): int
    {
        return count(array_filter($this->checks(), fn (Check $check): bool => $check->status !== CheckStatus::Ok));
    }

    private function cronCheck(): Check
    {
        $lastRun = $this->cron->lastRun();

        return new Check(
            'cron',
            $this->cron->isLate() ? CheckStatus::Error : CheckStatus::Ok,
            $lastRun?->locale('hu')->diffForHumans() ?? __('system.values.never'),
            __('system.hints.cron', ['minutes' => Cron::LATE_AFTER_MINUTES]),
        );
    }

    private function failedJobs(): Check
    {
        $count = DB::table('failed_jobs')->count();

        return new Check('failed_jobs', $count === 0 ? CheckStatus::Ok : CheckStatus::Warning, (string) $count, __('system.hints.failed_jobs'));
    }

    private function pendingJobs(): Check
    {
        $count = DB::table('jobs')->count();
        $stuck = DB::table('jobs')->where('available_at', '<', now()->subHour()->getTimestamp())->exists();

        return new Check('pending_jobs', $stuck ? CheckStatus::Warning : CheckStatus::Ok, (string) $count, __('system.hints.pending_jobs'));
    }

    private function mail(): Check
    {
        $configured = $this->configuration->mailIsConfigured();

        return new Check(
            'mail',
            $configured ? CheckStatus::Ok : CheckStatus::Warning,
            $configured ? $this->settings->string('mail.host') : __('system.values.not_configured'),
            __('system.hints.mail'),
        );
    }

    private function https(): Check
    {
        $secure = request()->isSecure();

        return new Check('https', $secure ? CheckStatus::Ok : CheckStatus::Warning, __($secure ? 'system.values.on' : 'system.values.off'), __('system.hints.https'));
    }

    /** Looked at from outside every night (WebExposure). */
    private function exposed(): Check
    {
        $exposed = $this->settings->string('system.exposed');

        return new Check('exposed', $exposed === 'yes' ? CheckStatus::Error : CheckStatus::Ok, __(match ($exposed) {
            'yes' => 'system.values.exposed',
            'no' => 'system.values.writable',
            default => 'system.values.not_measured',
        }), __('system.hints.exposed'));
    }

    /**
     * A proxy nobody named: every visitor looks like one, so five wrong
     * passwords or sent forms of anybody shut out everybody.
     *
     * @return list<Check>
     */
    private function proxy(): array
    {
        $request = request();

        if (config()->string('cms.trusted_proxies') !== '' || ! ($request->headers->has('X-Forwarded-For') || $request->headers->has('CF-Connecting-IP'))) {
            return [];
        }

        return [new Check('proxy', CheckStatus::Warning, (string) $request->ip(), __('system.hints.proxy'))];
    }

    private function debug(): Check
    {
        $debug = config()->boolean('app.debug');

        return new Check('debug', $debug ? CheckStatus::Warning : CheckStatus::Ok, __($debug ? 'system.values.on' : 'system.values.off'), __('system.hints.debug'));
    }

    private function disk(): Check
    {
        $used = $this->settings->integer('system.disk_usage');

        return new Check('disk', CheckStatus::Ok, $used === 0 ? __('system.values.not_measured') : (string) Number::fileSize($used, 1));
    }
}
