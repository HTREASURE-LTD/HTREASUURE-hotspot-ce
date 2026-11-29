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

    public function baseUrl(): string
    {
        return self::validUrl((string) $this->settings->getSettingValue(Setting::SMS_TERMII_URL)) ?? self::DEFAULT_URL;
    }

    public function isConfigured(): bool
    {
        return '' !== $this->key() && '' !== $this->sender();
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
     * @return array{ok: bool, message: string} message: Termii's message ID, or why it failed
     */
    public function send(string $phone, string $text): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'SMS is not set up'];
        }
        try {
            $response = $this->httpClient->request('POST', $this->baseUrl() . '/api/sms/send', [
                'json'    => [
                    'api_key' => $this->key(),
                    'to'      => $phone,
                    'from'    => $this->sender(),
                    'sms'     => self::plain($text),
                    'type'    => 'plain',
                    'channel' => $this->channel(),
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
