<?php

namespace App\Util;

use App\Entity\Setting;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Captive portal branding: business name, welcome text, accent colour, logo,
 * terms and whether to show the admin link. Values live in the settings table;
 * anything not set falls back to the HT Hotspot CE defaults.
 *
 * The logo is stored on the gateway (not as a URL) because clients that are
 * not logged in can only reach the gateway itself.
 */
class PortalBranding
{
    public const DEFAULT_NAME = 'HT Hotspot CE';
    public const DEFAULT_WELCOME = 'Welcome! Log in to get online.';
    public const DEFAULT_ACCENT = '#0f766e';

    /** Raster formats only: an uploaded SVG could carry script */
    public const LOGO_MIME_TYPES = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];
    public const LOGO_MAX_BYTES = 1024 * 1024;

    /** Defaults inherited from GRASE; not this hotspot's support contact */
    public const LEGACY_SUPPORT_NAMES = ['Tim White'];

    public function __construct(
        private readonly SettingsUtils $settingsUtils,
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.project_dir%/var/portal')]
        private readonly string $storageDir,
    ) {
    }

    /**
     * Everything the portal template needs, with defaults applied
     */
    public function forPortal(): array
    {
        $accent = $this->accentColour();

        return [
            'name'           => $this->stringSetting(Setting::PORTAL_BUSINESS_NAME) ?? self::DEFAULT_NAME,
            'welcome'        => $this->stringSetting(Setting::PORTAL_WELCOME_MESSAGE) ?? self::DEFAULT_WELCOME,
            'accent'         => $accent,
            'accentContrast' => self::contrastText($accent),
            'hasLogo'        => null !== $this->logoPath(),
            'openToday'      => $this->openToday(),
            'announcement'   => Announcement::current(Announcement::normalise($this->settingsUtils->getSettingValue(Setting::PORTAL_ANNOUNCEMENT))),
            'siteVisitsDays' => $this->siteVisitsNotice(),
            'headerStyle'    => $this->headerStyle(),
            'terms'          => $this->stringSetting(Setting::PORTAL_TERMS),
            'showAdminLink'  => (bool) $this->settingsUtils->getSettingValue(Setting::PORTAL_SHOW_ADMIN_LINK),
            'supportName'    => $this->supportName(),
            'supportLink'    => $this->supportName() ? $this->safeLink($this->stringSetting(Setting::SUPPORT_CONTACT_LINK)) : null,
        ];
    }

    /**
     * The support contact shown to customers. The GRASE defaults (its original
     * author) are treated as "not set" so customers never see them.
     */
    /**
     * Days site visits are kept, when they are recorded (the portal tells customers)
     */
    public function siteVisitsNotice(): ?int
    {
        $enabled = $this->settingsUtils->getSettingValue(Setting::SITE_VISITS_ENABLED);
        if (null !== $enabled && !$enabled) {
            return null;
        }
        $days = (int) $this->settingsUtils->getSettingValue(Setting::SITE_VISITS_DAYS);

        return $days >= 1 && $days <= \App\Network\SiteVisits::MAX_DAYS ? $days : \App\Network\SiteVisits::DEFAULT_DAYS;
    }

    public function headerStyle(): string
    {
        // The welcome message can only replace the logo when there is one
        $style = $this->stringSetting(Setting::PORTAL_HEADER_STYLE);

        return 'welcome' === $style && null !== $this->stringSetting(Setting::PORTAL_WELCOME_MESSAGE) ? 'welcome' : 'logo';
    }

    /**
     * Today's opening hours for the portal ("08:00–22:00", "closed"), or null when always open
     */
    public function openToday(): ?string
    {
        return OpeningHours::todayOf(OpeningHours::normalise($this->settingsUtils->getSettingValue(Setting::OPENING_HOURS)));
    }

    public function supportName(): ?string
    {
        $name = $this->stringSetting(Setting::SUPPORT_CONTACT_NAME);

        return in_array($name, self::LEGACY_SUPPORT_NAMES, true) ? null : $name;
    }

    public function supportLink(): ?string
    {
        return $this->supportName() ? $this->stringSetting(Setting::SUPPORT_CONTACT_LINK) : null;
    }

    public function accentColour(): string
    {
        $colour = $this->stringSetting(Setting::PORTAL_ACCENT_COLOUR);

        return self::isValidColour($colour) ? strtolower($colour) : self::DEFAULT_ACCENT;
    }

    public static function isValidColour(?string $colour): bool
    {
        return null !== $colour && 1 === preg_match('/^#[0-9a-fA-F]{6}$/', $colour);
    }

    /**
     * Black or white text, whichever reads better on the accent colour (WCAG relative luminance)
     */
    public static function contrastText(string $hex): string
    {
        $channel = static function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        $luminance = 0.2126 * $channel(substr($hex, 1, 2))
            + 0.7152 * $channel(substr($hex, 3, 2))
            + 0.0722 * $channel(substr($hex, 5, 2));

        // Contrast against white vs black; pick the higher
        return (1.05 / ($luminance + 0.05)) >= (($luminance + 0.05) / 0.05) ? '#ffffff' : '#111827';
    }

    /**
     * Absolute path of the current logo, or null if there is none
     */
    public function logoPath(): ?string
    {
        $file = $this->stringSetting(Setting::PORTAL_LOGO);
        if (null === $file || !preg_match('/^logo\.(png|jpg|webp)$/', $file)) {
            return null;
        }
        $path = $this->storageDir . '/' . $file;

        return is_file($path) ? $path : null;
    }

    public function logoMimeType(): ?string
    {
        $path = $this->logoPath();
        if (null === $path) {
            return null;
        }
        $ext = pathinfo($path, PATHINFO_EXTENSION);

        return array_search($ext, self::LOGO_MIME_TYPES, true) ?: null;
    }

    /**
     * Store an uploaded logo (already validated by the form) and record it
     */
    public function storeLogo(UploadedFile $file): void
    {
        $ext = self::LOGO_MIME_TYPES[$file->getMimeType()] ?? null;
        if (null === $ext) {
            throw new \InvalidArgumentException('Unsupported logo type');
        }
        if (!is_dir($this->storageDir)) {
            mkdir($this->storageDir, 0750, true);
        }
        $this->removeLogoFiles();
        $file->move($this->storageDir, 'logo.' . $ext);
        $this->setValue(Setting::PORTAL_LOGO, 'logo.' . $ext);
    }

    public function removeLogo(): void
    {
        $this->removeLogoFiles();
        $this->setValue(Setting::PORTAL_LOGO, '');
    }

    /**
     * Create or update a setting (the generic updater requires it to exist already)
     */
    public function setValue(string $name, mixed $value): void
    {
        $setting = $this->settingsUtils->getSetting($name);
        if (null === $setting) {
            $setting = new Setting($name);
            $setting->setValue($value);
            $this->em->persist($setting);
        } else {
            $this->settingsUtils->updateSetting($setting, $value);
        }
    }

    public function flush(): void
    {
        $this->em->flush();
    }

    private function removeLogoFiles(): void
    {
        foreach (self::LOGO_MIME_TYPES as $ext) {
            $path = $this->storageDir . '/logo.' . $ext;
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function stringSetting(string $name): ?string
    {
        $value = $this->settingsUtils->getSettingValue($name);
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return '' === $value ? null : $value;
    }

    /**
     * Only http(s) and mailto/tel links are shown to customers
     */
    private function safeLink(?string $link): ?string
    {
        if (null === $link) {
            return null;
        }

        return preg_match('#^(https?://|mailto:|tel:)#i', $link) ? $link : null;
    }
}
