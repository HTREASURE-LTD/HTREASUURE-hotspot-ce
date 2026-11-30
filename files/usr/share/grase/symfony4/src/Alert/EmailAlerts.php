<?php

namespace App\Alert;

use App\Entity\Setting;
use App\Health\HealthChecks;
use App\Mail\SmtpMailer;
use App\Report\DailyEmail;
use App\Util\PortalBranding;
use App\Util\SettingsUtils;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Email alerts (Settings > Email alerts): a failed or missing backup, low disk
 * space, a service that stopped, payments failing, and online sales far below
 * what is normal for that weekday and time.
 *
 * cron runs grase:alerts:run every 5 minutes. A problem is emailed when it
 * starts (or gets worse), again once a day while it lasts, and once more when
 * it is fixed. Mail goes through the SMTP server set in Settings > Daily email.
 */
class EmailAlerts
{
    public const DEFAULT_SALES_PERCENT = 30;
    /** Below this normal (₦2,000 by this time of day) a "low sales" alert would be noise */
    public const SALES_MIN_NORMAL_KOBO = 200000;
    /** Weeks of the same weekday that make "normal"; at least 2 with sales are needed */
    public const SALES_WEEKS = 4;
    public const REMIND_HOURS = 24;
    public const LOG_SIZE = 20;

    public function __construct(
        private readonly SettingsUtils $settings,
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
        private readonly HealthChecks $health,
        private readonly SmtpMailer $mailer,
        private readonly DailyEmail $dailyEmail,
        private readonly PortalBranding $branding,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isOn(): bool
    {
        return (bool) $this->settings->getSettingValue(Setting::ALERTS_ENABLED);
    }

    public function isEnabled(): bool
    {
        return $this->isOn() && [] !== $this->recipients() && $this->mailer->isConfigured();
    }

    /** Own list, else the daily email's */
    public function ownRecipients(): array
    {
        return DailyEmail::parseRecipients((string) $this->settings->getSettingValue(Setting::ALERTS_TO)) ?? [];
    }

    /** @return string[] */
    public function recipients(): array
    {
        $own = $this->ownRecipients();

        return [] !== $own ? $own : $this->dailyEmail->recipients();
    }

    /** Alert when today's sales so far are under this share of normal; 0 = no sales alert */
    public function salesPercent(): int
    {
        $value = $this->settings->getSettingValue(Setting::ALERTS_SALES_PERCENT);

        return null === $value || '' === $value ? self::DEFAULT_SALES_PERCENT : max(0, min(90, (int) $value));
    }

    /** @return list<array{time: string, subject: string, error: ?string}> newest first */
    public function log(): array
    {
        return $this->json(Setting::ALERTS_LOG);
    }

    /** @return array<string, array{level: string, since: string, sent: string, title: string, text: string}> problems emailed and not yet fixed */
    public function state(): array
    {
        return $this->json(Setting::ALERTS_STATE);
    }

    /**
     * What is wrong right now
     *
     * @return array<string, array{level: string, title: string, text: string}>
     */
    public function problems(\DateTimeImmutable $now): array
    {
        $problems = [];
        foreach ($this->health->run(false) as $check) {
            $id = $check['check'];
            $wanted = str_starts_with($id, 'service:') || 'disk' === $id || 'payments' === $id
                || ('backup' === $id && in_array($check['key'], ['health.backup.failed', 'health.backup.old'], true));
            if ($wanted && HealthChecks::OK !== $check['level']) {
                $title = match (true) {
                    str_starts_with($id, 'service:') => $this->translator->trans('alerts.title.service', ['service' => $check['params']['service'] ?? $id]),
                    'backup' === $id => $this->translator->trans('health.backup.failed' === $check['key'] ? 'alerts.title.backup_failed' : 'alerts.title.backup_old'),
                    default => $this->translator->trans('alerts.title.' . $id),
                };
                $problems[$id] = ['level' => $check['level'], 'title' => $title, 'text' => $this->translator->trans($check['key'], $check['params'])];
            }
        }
        $sales = $this->salesCheck($now);
        if (null !== $sales && $sales['low']) {
            $problems['sales'] = ['level' => HealthChecks::WARNING, 'title' => $this->translator->trans('alerts.title.sales'), 'text' => $this->translator->trans('alerts.sales.low', [
                'today'  => self::naira($sales['today_kobo']),
                'normal' => self::naira($sales['normal_kobo']),
                'time'   => $now->format('H:i'),
                'day'    => $now->format('l'),
            ])];
        }

        return $problems;
    }

    /**
     * Online sales today until now, against the average of the same weekday
     * until the same time over the last 4 weeks (only weeks since sales began)
     *
     * @return array{today_kobo: int, normal_kobo: int, weeks: int, low: bool}|null null when there is no normal yet or the alert is off
     */
    public function salesCheck(\DateTimeImmutable $now): ?array
    {
        $percent = $this->salesPercent();
        if (0 === $percent) {
            return null;
        }
        try {
            $first = $this->db->fetchOne("SELECT MIN(paid_at) FROM payment WHERE status = 'paid'");
            if (null === $first || false === $first) {
                return null;
            }
            $firstDay = (new \DateTimeImmutable((string) $first, $now->getTimezone()))->setTime(0, 0);
            $midnight = $now->setTime(0, 0);
            $sum = fn (\DateTimeImmutable $from, \DateTimeImmutable $to): int => (int) $this->db->fetchOne(
                "SELECT COALESCE(SUM(amount_kobo), 0) FROM payment WHERE status = 'paid' AND paid_at >= ? AND paid_at < ?",
                [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')]
            );
            $totals = [];
            for ($week = 1; $week <= self::SALES_WEEKS; ++$week) {
                $dayStart = $midnight->modify("-$week week");
                if ($dayStart < $firstDay) {
                    break;
                }
                $totals[] = $sum($dayStart, $dayStart->add($midnight->diff($now)));
            }
            if (count($totals) < 2) {
                return null;
            }
            $today = $sum($midnight, $now);
        } catch (\Throwable) {
            return null;
        }
        $normal = (int) round(array_sum($totals) / count($totals));

        return [
            'today_kobo'  => $today,
            'normal_kobo' => $normal,
            'weeks'       => count($totals),
            'low'         => $normal >= self::SALES_MIN_NORMAL_KOBO && $today * 100 < $normal * $percent,
        ];
    }

    /**
     * Compare with what was last emailed and send one email with what changed
     *
     * @return array{sent: bool, error: ?string, new: int, reminders: int, fixed: int}
     */
    public function run(\DateTimeImmutable $now): array
    {
        $result = ['sent' => false, 'error' => null, 'new' => 0, 'reminders' => 0, 'fixed' => 0];
        if (!$this->isEnabled()) {
            if ([] !== $this->state()) {
                // Switched off: start afresh when it is switched on again
                $this->settings->setSettingValue(Setting::ALERTS_STATE, []);
                $this->em->flush();
            }

            return $result;
        }
        $state = $this->state();
        $problems = $this->problems($now);
        $stamp = $now->format(\DateTimeInterface::ATOM);
        $new = $reminders = $fixed = [];
        foreach ($problems as $id => $problem) {
            $was = $state[$id] ?? null;
            if (null === $was || (HealthChecks::DANGER === $problem['level'] && HealthChecks::DANGER !== $was['level'])) {
                $new[$id] = $problem;
                $state[$id] = ['level' => $problem['level'], 'since' => $was['since'] ?? $stamp, 'sent' => $stamp, 'title' => $problem['title'], 'text' => $problem['text']];
            } elseif (new \DateTimeImmutable($was['sent']) <= $now->modify('-' . self::REMIND_HOURS . ' hours')) {
                $reminders[$id] = $problem + ['since' => $was['since']];
                $state[$id] = ['sent' => $stamp, 'title' => $problem['title'], 'text' => $problem['text'], 'level' => $problem['level']] + $was;
            }
        }
        foreach ($state as $id => $was) {
            if (!isset($problems[$id])) {
                $fixed[$id] = $was;
                unset($state[$id]);
            }
        }
        $result = ['new' => count($new), 'reminders' => count($reminders), 'fixed' => count($fixed)] + $result;
        if ([] === $new && [] === $reminders && [] === $fixed) {
            return $result;
        }
        $mail = $this->render($now, $new, $reminders, $fixed, array_diff_key($problems, $new, $reminders));
        $error = $this->mailer->send($this->recipients(), $mail['subject'], $mail['html'], $mail['text'], $this->branding->forPortal()['name']);
        $this->addToLog($now, $mail['subject'], $error);
        if (null === $error) {
            // Only remembered once sent: a failed send is tried again next run
            $this->settings->setSettingValue(Setting::ALERTS_STATE, $state);
        } else {
            $this->logger->warning('Alert email not sent', ['error' => $error]);
        }
        $this->em->flush();

        return ['sent' => null === $error, 'error' => $error] + $result;
    }

    /** A sample alert with what is wrong now (or "all fine"), to check the email arrives */
    public function sendTest(\DateTimeImmutable $now): ?string
    {
        $to = $this->recipients();
        if ([] === $to) {
            return 'No recipients';
        }
        $problems = $this->problems($now);
        $mail = $this->render($now, [], [], [], $problems, true);
        $error = $this->mailer->send($to, $mail['subject'], $mail['html'], $mail['text'], $this->branding->forPortal()['name']);
        $this->addToLog($now, $mail['subject'], $error);
        $this->em->flush();

        return $error;
    }

    /**
     * @return array{subject: string, html: string, text: string}
     */
    public function render(\DateTimeImmutable $now, array $new, array $reminders, array $fixed, array $still = [], bool $test = false): array
    {
        $name = $this->branding->forPortal()['name'];
        if ($test) {
            $subject = $this->translator->trans('alerts.subject.test', ['name' => $name]);
        } elseif ([] !== $new || [] !== $reminders) {
            $first = ([] !== $new ? reset($new) : reset($reminders))['title'];
            $subject = $this->translator->trans('alerts.subject.problem', ['name' => $name, 'first' => $first, 'more' => count($new) + count($reminders) - 1]);
        } else {
            $first = reset($fixed)['title'] ?? '';
            $subject = $this->translator->trans('alerts.subject.fixed', ['name' => $name, 'first' => $first, 'more' => count($fixed) - 1]);
        }
        $vars = ['name' => $name, 'now' => $now, 'new' => $new, 'reminders' => $reminders, 'fixed' => $fixed, 'still' => $still, 'test' => $test];

        return [
            'subject' => $subject,
            'html'    => $this->twig->render('emails/alert.html.twig', $vars),
            'text'    => $this->twig->render('emails/alert.txt.twig', $vars),
        ];
    }

    public static function naira(int $kobo): string
    {
        return '₦' . number_format($kobo / 100, $kobo % 100 ? 2 : 0);
    }

    private function addToLog(\DateTimeImmutable $now, string $subject, ?string $error): void
    {
        $log = $this->log();
        array_unshift($log, ['time' => $now->format(\DateTimeInterface::ATOM), 'subject' => $subject, 'error' => null === $error ? null : mb_substr($error, 0, 200)]);
        $this->settings->setSettingValue(Setting::ALERTS_LOG, array_slice($log, 0, self::LOG_SIZE));
    }

    /** A JSON setting as plain arrays (the entity hands back objects) */
    private function json(string $setting): array
    {
        $value = json_decode((string) json_encode($this->settings->getSettingValue($setting)), true);

        return is_array($value) ? $value : [];
    }
}
