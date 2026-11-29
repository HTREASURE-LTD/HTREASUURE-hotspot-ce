<?php

namespace App\Data;

use App\Entity\Setting;
use App\Util\PortalBranding;
use App\Util\SettingsUtils;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Form data for Settings > Portal
 */
class PortalSettingsData
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 60)]
    public ?string $businessName = null;

    #[Assert\Length(max: 300)]
    public ?string $welcomeMessage = null;

    #[Assert\Choice(choices: ['logo', 'welcome'])]
    public string $headerStyle = 'logo';

    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^#[0-9a-fA-F]{6}$/', message: 'Use a colour like #0f766e')]
    public ?string $accentColour = null;

    #[Assert\Image(
        maxSize: PortalBranding::LOGO_MAX_BYTES,
        mimeTypes: ['image/png', 'image/jpeg', 'image/webp'],
        mimeTypesMessage: 'Upload a PNG, JPEG or WebP image',
        maxWidth: 4000,
        maxHeight: 4000,
    )]
    public ?UploadedFile $logo = null;

    public bool $removeLogo = false;

    #[Assert\Length(max: 5000)]
    public ?string $terms = null;

    public bool $showAdminLink = false;

    public bool $rememberDevices = true;

    #[Assert\Length(max: 32)]
    public ?string $wifiName = null;

    #[Assert\Length(max: 60)]
    public ?string $supportName = null;

    #[Assert\Length(max: 255)]
    #[Assert\Regex(pattern: '#^(https?://|mailto:|tel:)#i', message: 'Start with https://, mailto: or tel:')]
    public ?string $supportLink = null;

    #[Assert\Callback]
    public function validateHeader(\Symfony\Component\Validator\Context\ExecutionContextInterface $context): void
    {
        if ('welcome' === $this->headerStyle && '' === trim((string) $this->welcomeMessage)) {
            $context->buildViolation('grase.form.portal.header-style.needs-welcome')
                ->setTranslationDomain('messages')
                ->atPath('welcomeMessage')
                ->addViolation();
        }
    }

    public static function load(SettingsUtils $settingsUtils, PortalBranding $branding): self
    {
        $portal = $branding->forPortal();
        $data = new self();
        $data->businessName = $portal['name'];
        $data->welcomeMessage = $portal['welcome'];
        $data->headerStyle = 'welcome' === $settingsUtils->getSettingValue(Setting::PORTAL_HEADER_STYLE) ? 'welcome' : 'logo';
        $data->accentColour = $portal['accent'];
        $data->terms = $portal['terms'];
        $data->showAdminLink = $portal['showAdminLink'];
        $data->wifiName = $settingsUtils->getSettingValue(Setting::PORTAL_WIFI_NAME);
        $remember = $settingsUtils->getSettingValue(Setting::PORTAL_REMEMBER_DEVICES);
        $data->rememberDevices = null === $remember || (bool) $remember;
        $data->supportName = $branding->supportName();
        $data->supportLink = $branding->supportLink();

        return $data;
    }

    public function save(PortalBranding $branding): void
    {
        $branding->setValue(Setting::PORTAL_BUSINESS_NAME, trim((string) $this->businessName));
        $branding->setValue(Setting::PORTAL_WELCOME_MESSAGE, trim((string) $this->welcomeMessage));
        $branding->setValue(Setting::PORTAL_HEADER_STYLE, $this->headerStyle);
        $branding->setValue(Setting::PORTAL_ACCENT_COLOUR, strtolower((string) $this->accentColour));
        $branding->setValue(Setting::PORTAL_TERMS, trim((string) $this->terms));
        $branding->setValue(Setting::PORTAL_SHOW_ADMIN_LINK, $this->showAdminLink);
        $branding->setValue(Setting::PORTAL_WIFI_NAME, trim((string) $this->wifiName));
        $branding->setValue(Setting::PORTAL_REMEMBER_DEVICES, $this->rememberDevices);
        $branding->setValue(Setting::SUPPORT_CONTACT_NAME, trim((string) $this->supportName));
        $branding->setValue(Setting::SUPPORT_CONTACT_LINK, trim((string) $this->supportLink));
        if ($this->logo instanceof UploadedFile) {
            $branding->storeLogo($this->logo);
        } elseif ($this->removeLogo) {
            $branding->removeLogo();
        }
        $branding->flush();
    }
}
