<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints\Json;
use Symfony\Component\Validator\Mapping\ClassMetadata;

#[ORM\Table(name: 'settings')]
#[ORM\Entity]
class Setting
{
    /**
     * @var string
     */
    #[ORM\Id]
    #[ORM\Column(name: 'setting', type: 'string', length: 30, nullable: false)]
    private $name;

    /**
     * @var string
     */
    #[ORM\Column(name: 'value', type: 'string', length: 2000, nullable: false)]
    private $value;

    public const MB_OPTIONS = 'mbOptions';
    public const TIME_OPTIONS = 'timeOptions';

    public const PASSWORD_LENGTH = 'passwordLength';
    public const USERNAME_LENGTH = 'usernameLength';

    public const AUTO_CREATE_GROUP = 'autocreategroup';
    public const AUTO_CREATE_PASSWORD = 'autocreatepassword';
    public const SUPPORT_CONTACT_LINK = 'supportContactLink';
    public const SUPPORT_CONTACT_NAME = 'supportContactName';
    public const WEBSITE_LINK = 'websiteLink';
    public const WEBSITE_NAME = 'websiteName';

    public const NETWORK_LAST_CHANGED = 'lastnetworkconf';
    public const NETWORK_LAN_INTERFACE = 'networkLanInterface';
    public const NETWORK_LAN_IP = 'networkLanIP';
    public const NETWORK_LAN_MASK = 'networkLanMask';
    public const NETWORK_WAN_INTERFACE = 'networkWanInterface';
    public const NETWORK_DNS_SERVERS = 'networkDNSServers';
    public const NETWORK_BOGUS_NX = 'networkBogusNX'; // IP addresses that are bogus NX records, so should be converted to a NX record

    public const FIRST_RUN_WIZARD_VERSION = 'firstRunWizard';

    // Captive portal branding (Settings > Portal)
    public const PORTAL_BUSINESS_NAME = 'portalBusinessName';
    public const PORTAL_WELCOME_MESSAGE = 'portalWelcomeMessage';
    public const PORTAL_ACCENT_COLOUR = 'portalAccentColour';
    public const PORTAL_LOGO = 'portalLogo';
    public const PORTAL_TERMS = 'portalTerms';
    public const PORTAL_SHOW_ADMIN_LINK = 'portalShowAdminLink';
    public const PORTAL_WIFI_NAME = 'portalWifiName';
    public const PORTAL_REMEMBER_DEVICES = 'portalRememberDevices';
    /** 'logo' (logo + business name) or 'welcome' (the welcome message replaces the logo) */
    public const PORTAL_HEADER_STYLE = 'portalHeaderStyle';
    // Paid access (Settings > Payments). A provider is on when its secret key is set.
    /** Record the sites logged-in customers visit (Sessions > Site visits) */
    public const SITE_VISITS_ENABLED = 'siteVisitsEnabled';
    public const SITE_VISITS_DAYS = 'siteVisitsDays';

    /** Sites reachable before login (managed in Settings > Walled garden) */
    public const WALLED_GARDEN = 'walledGarden';
    public const WALLED_GARDEN_RESTART_PENDING = 'walledGardenRestartPending';

    /** Every staff account must use two-step login (Admin > Staff accounts) */
    public const TWO_STEP_REQUIRED = 'twoStepRequired';

    /** Wi-Fi opening hours (Settings > Opening hours), written to groups as Login-Time */
    public const OPENING_HOURS = 'openingHours';

    /** Slow heavy users (Settings > Fair use) */
    public const FAIR_USE = 'fairUse';
    /** Ask logged-in customers to rate the Wi-Fi (Reports > Feedback); on unless switched off */
    public const FEEDBACK_ENABLED = 'feedbackEnabled';

    /** A short message or offer on the login page (Settings > Announcement) */
    public const PORTAL_ANNOUNCEMENT = 'portalAnnouncement';

    /** Free daily trial: minutes per device per day (Settings > Free trial) */
    public const FREE_TRIAL_MINUTES = 'freeTrialMinutes';

    public const PAYMENTS_ENABLED = 'paymentsEnabled';
    public const PAYMENTS_PAYSTACK_SECRET = 'paymentsPaystackSecret';
    public const PAYMENTS_FLUTTERWAVE_SECRET = 'paymentsFlutterwaveSecret';
    public const PAYMENTS_FLUTTERWAVE_HASH = 'paymentsFlutterwaveHash';

    /** Voucher by SMS after payment (Settings > SMS), sent with Termii */
    public const SMS_ENABLED = 'smsEnabled';
    public const SMS_TERMII_KEY = 'smsTermiiKey';
    public const SMS_TERMII_SENDER = 'smsTermiiSender';
    public const SMS_TERMII_CHANNEL = 'smsTermiiChannel';
    public const SMS_TERMII_URL = 'smsTermiiUrl';
    /** How vouchers go out: sms, whatsapp or both */
    public const SMS_DELIVERY = 'smsDelivery';
    /** The WhatsApp device name on the Termii account */
    public const SMS_WHATSAPP_FROM = 'smsWhatsappFrom';

    /** Daily sales email (Settings > Daily email) and the SMTP server it is sent through */
    public const DAILY_EMAIL_ENABLED = 'dailyEmailEnabled';
    public const DAILY_EMAIL_TO = 'dailyEmailTo';
    public const DAILY_EMAIL_TIME = 'dailyEmailTime';
    public const DAILY_EMAIL_LAST_SENT = 'dailyEmailLastSent';
    public const SMTP_HOST = 'smtpHost';
    public const SMTP_PORT = 'smtpPort';
    public const SMTP_SECURITY = 'smtpSecurity';
    public const SMTP_USER = 'smtpUser';
    public const SMTP_PASSWORD = 'smtpPassword';
    public const SMTP_FROM = 'smtpFrom';
    /** Email alerts (Settings > Email alerts) */
    public const ALERTS_ENABLED = 'alertsEnabled';
    public const ALERTS_TO = 'alertsTo';
    public const ALERTS_SALES_PERCENT = 'alertsSalesPercent';
    /** What has been emailed and is not fixed yet (JSON) */
    public const ALERTS_STATE = 'alertsState';
    /** The last alert emails sent (JSON) */
    public const ALERTS_LOG = 'alertsLog';

    /** Never shown or logged: edited only in Settings > Payments, SMS and Daily email */
    public const SECRET_SETTINGS = [self::PAYMENTS_PAYSTACK_SECRET, self::PAYMENTS_FLUTTERWAVE_SECRET, self::PAYMENTS_FLUTTERWAVE_HASH, self::SMS_TERMII_KEY, self::SMTP_PASSWORD];

    public static function isSecret(string $name): bool
    {
        return in_array($name, self::SECRET_SETTINGS, true);
    }

    public const BOOLEAN_SETTINGS = [
    ];

    public const STRING_SETTINGS = [
        self::AUTO_CREATE_GROUP,
        self::AUTO_CREATE_PASSWORD,
        self::SUPPORT_CONTACT_LINK,
        self::SUPPORT_CONTACT_NAME,
        self::WEBSITE_LINK,
        self::WEBSITE_NAME,
        self::NETWORK_WAN_INTERFACE,
        self::NETWORK_LAN_INTERFACE,
        self::NETWORK_LAN_IP,
        self::NETWORK_LAN_MASK,
    ];

    public const NUMERIC_SETTINGS = [
        self::USERNAME_LENGTH,
        self::PASSWORD_LENGTH,
    ];

    public const ARRAY_SETTINGS = [
        self::NETWORK_BOGUS_NX,
        self::NETWORK_DNS_SERVERS,
        self::MB_OPTIONS,
        self::TIME_OPTIONS,
    ];

    /**
     * Setting constructor.
     *
     * @param string $name
     */
    public function __construct($name)
    {
        $this->setName($name);
    }

    /**
     * @return string
     */
    public function getName()
    {
        return $this->name;
    }

    /**
     * @param string $name
     */
    public function setName($name)
    {
        $this->name = $name;
    }

    /**
     * @return mixed
     */
    public function getValue()
    {
        return json_decode($this->getRawValue());
    }

    /**
     * @param mixed $value
     */
    public function setValue($value)
    {
        $this->setRawValue(json_encode($value));
    }

    /**
     * @return string
     */
    public function getRawValue()
    {
        return $this->value;
    }

    /**
     * @param string $value
     */
    public function setRawValue($value)
    {
        $this->value = $value;
    }

    /**
     * Define a validator for value's so they'll always be proper JSON going forward
     *
     * @param ClassMetadata $metadata
     */
    public static function loadValidatorMetadata(ClassMetadata $metadata)
    {
        $metadata->addPropertyConstraint('value', new Json());
    }
}
