<?php

namespace App\Util;

use App\Entity\Setting;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * The QR code on a voucher: it opens the hotspot's login page with the
 * username and password filled in (the customer then taps Log in).
 *
 * The phone must be on the hotspot's Wi-Fi: the link is the gateway's LAN
 * address. The credentials go in the URL fragment, which the browser never
 * sends to a server; the portal page reads it and removes it from the address
 * bar.
 */
class VoucherQr
{
    public const DEFAULT_LAN_IP = '10.1.0.1';

    public function __construct(private readonly SettingsUtils $settings)
    {
    }

    public function loginUrl(string $username, string $password): string
    {
        $lanIp = (string) $this->settings->getSettingValue(Setting::NETWORK_LAN_IP);
        $lanIp = filter_var($lanIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $lanIp : self::DEFAULT_LAN_IP;

        return sprintf('http://%s/grase/uam#u=%s&p=%s', $lanIp, rawurlencode($username), rawurlencode($password));
    }

    /** Inline SVG (no XML header), dark modules only, class "qr-dark" */
    public function svg(string $username, string $password): string
    {
        return (new QRCode(new QROptions([
            'outputInterface'  => QRMarkupSVG::class,
            'outputBase64'     => false,
            'eccLevel'         => EccLevel::M,
            'addQuietzone'     => true,
            'quietzoneSize'    => 1,
            'svgAddXmlHeader'  => false,
            'drawLightModules' => false,
        ])))->render($this->loginUrl($username, $password));
    }
}
