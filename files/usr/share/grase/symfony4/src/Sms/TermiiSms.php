<?php

namespace App\Sms;

use App\Entity\Setting;
use App\Util\SettingsUtils;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sending SMS with Termii (https://developers.termii.com/messaging-api).
 * The API key is entered in Settings > SMS and never shown again.
 */
class TermiiSms
{
    public const DEFAULT_URL = 'https://api.ng.termii.com';
    /** "dnd" reaches numbers on Do-Not-Disturb (needs an approved sender ID); "generic" does not */
    public const CHANNELS = ['dnd', 'generic'];
    /** How vouchers are sent: by SMS, by WhatsApp (from the WhatsApp device on the Termii account), or both */
    public const DELIVERY = ['sms', 'whatsapp', 'both'];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SettingsUtils $settings,
    ) {
    }

    public function key(): string
    {
        return trim((string) $this->settings->getSettingValue(Setting::SMS_TERMII_KEY));
    }

    public function sender(): string
    {
        return trim((string) $this->settings->getSettingValue(Setting::SMS_TERMII_SENDER));
    }

    public function channel(): string
    {
        $channel = (string) $this->settings->getSettingValue(Setting::SMS_TERMII_CHANNEL);

        return in_array($channel, self::CHANNELS, true) ? $channel : 'dnd';
    }

    public function delivery(): string
    {
        $delivery = (string) $this->settings->getSettingValue(Setting::SMS_DELIVERY);

        return in_array($delivery, self::DELIVERY, true) ? $delivery : 'sms';
    }

    public function whatsappFrom(): string
    {
        return trim((string) $this->settings->getSettingValue(Setting::SMS_WHATSAPP_FROM));
    }

    /** @return list<string> 'sms' and/or 'whatsapp', in the order they are tried */
    public function channels(): array
    {
        return match ($this->delivery()) {
            'whatsapp' => ['whatsapp'],
            'both'     => ['sms', 'whatsapp'],
            default    => ['sms'],
        };
    }

    public function baseUrl(): string
    {
        return self::validUrl((string) $this->settings->getSettingValue(Setting::SMS_TERMII_URL)) ?? self::DEFAULT_URL;
    }

    public function isConfigured(): bool
    {
        if ('' === $this->key()) {
            return false;
        }
        foreach ($this->channels() as $channel) {
            if ('' === ('whatsapp' === $channel ? $this->whatsappFrom() : $this->sender())) {
                return false;
            }
        }

        return true;
    }

    public function isEnabled(): bool
    {
        return (bool) $this->settings->getSettingValue(Setting::SMS_ENABLED) && $this->isConfigured();
    }

    /**
     * Termii's base URL for the account (shown in the Termii dashboard). Only
     * https on a termii.com host, so the key is never sent anywhere else.
     */
    public static function validUrl(string $url): ?string
    {
        $url = rtrim(trim($url), '/');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (1 !== preg_match('#^https://[^/?\#@:]+$#i', $url) || ('termii.com' !== $host && !str_ends_with($host, '.termii.com'))) {
            return null;
        }

        return 'https://' . $host;
    }

    /** A sender ID: 3 to 11 letters, digits or spaces (the operators' limit) */
    public static function validSender(string $sender): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9 ]{2,10}$/', trim($sender));
    }

    /** A WhatsApp device name as shown in the Termii dashboard: letters, digits, spaces, hyphens, underscores */
    public static function validDevice(string $device): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{0,49}$/', trim($device));
    }

    /**
     * A Nigerian mobile number in international form without "+" (2348031234567),
     * from what a customer types (0803 123 4567, +234 803…, 234803…). Null if it is not one.
     */
    public static function normalisePhone(string $input): ?string
    {
        $digits = preg_replace('/[\s().-]/', '', trim($input)) ?? '';
        if (str_starts_with($digits, '+')) {
            $digits = substr($digits, 1);
        }
        if (1 === preg_match('/^0([789][01]\d{8})$/', $digits, $m)) {
            $digits = '234' . $m[1];
        }

        return 1 === preg_match('/^234[789][01]\d{8}$/', $digits) ? $digits : null;
    }

    /** 2348031234567 → 0803•••4567, for showing which number got the SMS */
    public static function maskPhone(string $phone): string
    {
        $local = str_starts_with($phone, '234') ? '0' . substr($phone, 3) : $phone;

        return substr($local, 0, 4) . '•••' . substr($local, -4);
    }

    /**
     * Plain ASCII text: one accented letter ("Café") would make the whole SMS
     * Unicode, which fits 70 characters instead of 160 and can cost two SMS
     */
    public static function plain(string $text): string
    {
        $text = str_replace('₦', 'N', $text);
        $ascii = class_exists(\Transliterator::class)
            ? \Transliterator::create('Any-Latin; Latin-ASCII')?->transliterate($text)
            : @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);

        return preg_replace('/[^\x20-\x7E\n]/', '', is_string($ascii) ? $ascii : $text) ?? '';
    }

    /**
     * Send through every channel chosen in Settings > SMS ("Send vouchers by").
     * ok when at least one got through. With one channel, message is that
     * channel's result as from send(); with both, "SMS: …; WhatsApp: …".
     *
     * @return array{ok: bool, message: string, sent: list<string>} sent: the channels that got through
     */
    public function sendAll(string $phone, string $text): array
    {
        $channels = $this->channels();
        $results = [];
        foreach ($channels as $channel) {
            $results[$channel] = $this->send($phone, $text, $channel);
        }
        $sent = array_keys(array_filter($results, static fn (array $r) => $r['ok']));
        if (1 === count($results)) {
            $only = reset($results);
            $message = ('whatsapp' === $channels[0] ? 'WhatsApp: ' : '') . $only['message'];
        } else {
            $message = implode('; ', array_map(
                static fn (string $c, array $r) => ('whatsapp' === $c ? 'WhatsApp' : 'SMS') . ($r['ok'] ? ': ' : ' failed: ') . $r['message'],
                array_keys($results), $results
            ));
        }

        return ['ok' => [] !== $sent, 'message' => mb_substr($message, 0, 250), 'sent' => $sent];
    }

    /**
     * Which channels a stored result (payment.sms_message of a sent payment) says got through
     *
     * @return list<string>
     */
    public static function sentChannels(?string $message): array
    {
        $message = (string) $message;
        if (str_starts_with($message, 'WhatsApp: ')) {
            return ['whatsapp'];
        }
        if (!str_starts_with($message, 'SMS')) {
            return ['sms'];
        }
        $sent = [];
        foreach (explode('; ', $message) as $part) {
            if (str_starts_with($part, 'SMS: ')) {
                $sent[] = 'sms';
            } elseif (str_starts_with($part, 'WhatsApp: ')) {
                $sent[] = 'whatsapp';
            }
        }

        return $sent;
    }

    /**
     * @param string|null $channel 'sms' (default) or 'whatsapp'
     *
     * @return array{ok: bool, message: string} message: Termii's message ID, or why it failed
     */
    public function send(string $phone, string $text, ?string $channel = null): array
    {
        $whatsapp = 'whatsapp' === $channel;
        $from = $whatsapp ? $this->whatsappFrom() : $this->sender();
        if ('' === $this->key() || '' === $from) {
            return ['ok' => false, 'message' => $whatsapp ? 'WhatsApp is not set up' : 'SMS is not set up'];
        }
        try {
            $response = $this->httpClient->request('POST', $this->baseUrl() . '/api/sms/send', [
                'json'    => [
                    'api_key' => $this->key(),
                    'to'      => $phone,
                    'from'    => $from,
                    'sms'     => $whatsapp ? $text : self::plain($text),
                    'type'    => 'plain',
                    'channel' => $whatsapp ? 'whatsapp' : $this->channel(),
                ],
                'timeout' => 15,
            ]);
            $status = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (ExceptionInterface $e) {
            return ['ok' => false, 'message' => mb_substr('Termii request failed: ' . $e->getMessage(), 0, 250)];
        }
        if ($status >= 200 && $status < 300 && isset($data['message_id']) && '' !== (string) $data['message_id']) {
            return ['ok' => true, 'message' => mb_substr((string) $data['message_id'], 0, 100)];
        }

        return ['ok' => false, 'message' => mb_substr('Termii: ' . (is_string($data['message'] ?? null) ? $data['message'] : 'HTTP ' . $status), 0, 250)];
    }
}
