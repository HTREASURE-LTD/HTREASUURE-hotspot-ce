<?php

namespace App\Report;

use App\Entity\Setting;
use App\Mail\SmtpMailer;
use App\Util\OpeningHours;
use App\Util\PortalBranding;
use App\Util\SettingsUtils;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The daily sales email: today's figures, sent once a day at the time set in
 * Settings > Daily email (cron runs grase:daily-email:send every few minutes)
 */
class DailyEmail
{
    public const MAX_RECIPIENTS = 5;
    public const DEFAULT_TIME = '21:00';

    public function __construct(
        private readonly SettingsUtils $settings,
        private readonly EntityManagerInterface $em,
        private readonly SmtpMailer $mailer,
        private readonly DailySummary $summary,
        private readonly PortalBranding $branding,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function isEnabled(): bool
    {
        return (bool) $this->settings->getSettingValue(Setting::DAILY_EMAIL_ENABLED) && [] !== $this->recipients() && $this->mailer->isConfigured();
    }

    /** @return string[] */
    public function recipients(): array
    {
        return self::parseRecipients((string) $this->settings->getSettingValue(Setting::DAILY_EMAIL_TO)) ?? [];
    }

    public function sendTime(): string
    {
        return OpeningHours::validTime($this->settings->getSettingValue(Setting::DAILY_EMAIL_TIME)) ?? self::DEFAULT_TIME;
    }

    public function lastSent(): ?string
    {
        $value = (string) $this->settings->getSettingValue(Setting::DAILY_EMAIL_LAST_SENT);

        return '' === $value ? null : $value;
    }

    /**
     * "a@x.com, b@y.com" (commas, semicolons, spaces or new lines) → list; null when one is not an address
     *
     * @return string[]|null
     */
    public static function parseRecipients(string $input): ?array
    {
        $list = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', strtolower($input)) ?: []))));
        foreach ($list as $address) {
            if (false === filter_var($address, FILTER_VALIDATE_EMAIL) || strlen($address) > 254) {
                return null;
            }
        }

        return $list;
    }

    /**
     * Is it time to send today's email (and it has not gone yet)?
     */
    public function isDue(\DateTimeImmutable $now): bool
    {
        return $this->isEnabled() && $now->format('H:i') >= $this->sendTime() && $this->lastSent() !== $now->format('Y-m-d');
    }

    /**
     * @return array{subject: string, html: string, text: string}
     */
    public function render(\DateTimeImmutable $day): array
    {
        $summary = $this->summary->forDay($day);
        $name = $this->branding->forPortal()['name'];
        $vars = ['s' => $summary, 'name' => $name, 'day' => $day];
        $subject = $this->translator->trans('daily_email.subject', [
            'name' => $name, 'date' => $day->format('D j M'), 'total' => '₦' . number_format($summary['sales']['total_kobo'] / 100),
        ]);

        return [
            'subject' => $subject,
            'html'    => $this->twig->render('emails/daily_summary.html.twig', $vars),
            'text'    => $this->twig->render('emails/daily_summary.txt.twig', $vars),
        ];
    }

    /**
     * Send the summary of a day
     *
     * @param string[]|null $to defaults to the saved recipients
     *
     * @return string|null null when sent, otherwise why not
     */
    public function send(\DateTimeImmutable $day, ?array $to = null, bool $markSent = false): ?string
    {
        $to ??= $this->recipients();
        if ([] === $to) {
            return 'No recipients';
        }
        $mail = $this->render($day);
        $error = $this->mailer->send($to, $mail['subject'], $mail['html'], $mail['text'], $this->branding->forPortal()['name']);
        if (null !== $error) {
            $this->logger->warning('Daily sales email not sent', ['date' => $day->format('Y-m-d'), 'error' => $error]);

            return $error;
        }
        if ($markSent) {
            $this->settings->setSettingValue(Setting::DAILY_EMAIL_LAST_SENT, $day->format('Y-m-d'));
            $this->em->flush();
        }

        return null;
    }
}
