<?php

namespace App\Mail;

use App\Entity\Setting;
use App\Util\SettingsUtils;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Sends email through the SMTP server set in Settings > Daily email (a Gmail,
 * Zoho or hosting account, for example). The password is never shown again.
 */
class SmtpMailer
{
    public const SECURITY = ['tls', 'ssl', 'none'];
    public const DEFAULT_PORTS = ['tls' => 587, 'ssl' => 465, 'none' => 25];

    /**
     * Test hook: receives each email instead of an SMTP server. Return null when
     * sent, or an error message.
     *
     * @var null|callable(Email): ?string
     */
    public static $sender = null;

    public function __construct(private readonly SettingsUtils $settings)
    {
    }

    /** @return array{host: string, port: int, security: string, user: string, password: string, from: string} */
    public function config(): array
    {
        $security = (string) $this->settings->getSettingValue(Setting::SMTP_SECURITY);
        $security = in_array($security, self::SECURITY, true) ? $security : 'tls';
        $port = (int) $this->settings->getSettingValue(Setting::SMTP_PORT);

        return [
            'host'     => trim((string) $this->settings->getSettingValue(Setting::SMTP_HOST)),
            'port'     => $port >= 1 && $port <= 65535 ? $port : self::DEFAULT_PORTS[$security],
            'security' => $security,
            'user'     => trim((string) $this->settings->getSettingValue(Setting::SMTP_USER)),
            'password' => (string) $this->settings->getSettingValue(Setting::SMTP_PASSWORD),
            'from'     => trim((string) $this->settings->getSettingValue(Setting::SMTP_FROM)),
        ];
    }

    public function isConfigured(): bool
    {
        $c = $this->config();

        return '' !== $c['host'] && '' !== $c['from'];
    }

    /** A host name or IPv4 address, nothing else (no scheme, path or port) */
    public static function validHost(string $host): bool
    {
        return strlen($host) <= 253 && (
            1 === preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $host)
            || false !== filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
        );
    }

    /**
     * @param string[] $to
     *
     * @return string|null null when sent, otherwise why not
     */
    public function send(array $to, string $subject, string $html, string $text, string $fromName): ?string
    {
        if (!$this->isConfigured()) {
            return 'Email is not set up';
        }
        $c = $this->config();
        $email = (new Email())
            ->from(new Address($c['from'], mb_substr($fromName, 0, 60)))
            ->to(...$to)
            ->subject($subject)
            ->html($html)
            ->text($text);
        if (null !== self::$sender) {
            return (self::$sender)($email);
        }
        try {
            $transport = new EsmtpTransport($c['host'], $c['port'], 'ssl' === $c['security']);
            if ('none' === $c['security']) {
                $transport->setAutoTls(false);
            } elseif ('tls' === $c['security']) {
                $transport->setRequireTls(true);
            }
            if ('' !== $c['user']) {
                $transport->setUsername($c['user']);
                $transport->setPassword($c['password']);
            }
            $transport->getStream()->setTimeout(20);
            $transport->send($email);
        } catch (TransportExceptionInterface $e) {
            // Never echo the password back (some servers repeat the login)
            $message = '' !== $c['password'] ? str_replace($c['password'], '••••', $e->getMessage()) : $e->getMessage();

            return mb_substr($message, 0, 300);
        }

        return null;
    }
}
