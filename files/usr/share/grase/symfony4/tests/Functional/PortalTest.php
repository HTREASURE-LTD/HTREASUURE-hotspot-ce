<?php

namespace App\Tests\Functional;

use App\Entity\Radmin\User as AdminUser;
use App\Entity\Setting;
use App\Util\PortalBranding;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Captive portal page and its branding (Settings > Portal)
 */
class PortalTest extends WebTestCase
{
    private const ADMIN = 'phpunit-portal';
    private const PORTAL_URL = '/uam?res=notyet&challenge=00112233445566778899aabbccddeeff&uamip=10.1.0.1&uamport=3990';
    // 1x1 transparent PNG
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private KernelBrowser $client;
    private Connection $db;
    private array $savedSettings = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->db = static::getContainer()->get('doctrine.dbal.default_connection');
        try {
            $this->db->executeQuery('SELECT 1 FROM auth LIMIT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Test database not available: ' . $e->getMessage());
        }
        // Remember settings this test touches, so other tests see the install as it was
        foreach ($this->touchedSettings() as $name) {
            $this->savedSettings[$name] = $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [$name]);
        }
        $this->db->delete('auth', ['username' => self::ADMIN]);
        $this->db->insert('auth', ['username' => self::ADMIN, 'password' => 'unused', 'role' => 'ROLE_SUPERADMIN']);
    }

    protected function tearDown(): void
    {
        static::getContainer()->get(PortalBranding::class)->removeLogo();
        foreach ($this->savedSettings as $name => $value) {
            $this->db->delete('settings', ['setting' => $name]);
            if (false !== $value) {
                $this->db->insert('settings', ['setting' => $name, 'value' => $value]);
            }
        }
        $this->db->delete('auth', ['username' => self::ADMIN]);
        parent::tearDown();
    }

    private function touchedSettings(): array
    {
        return [Setting::PORTAL_BUSINESS_NAME, Setting::PORTAL_WELCOME_MESSAGE, Setting::PORTAL_ACCENT_COLOUR,
            Setting::PORTAL_LOGO, Setting::PORTAL_TERMS, Setting::PORTAL_SHOW_ADMIN_LINK, Setting::AUTO_CREATE_GROUP,
            Setting::SUPPORT_CONTACT_NAME, Setting::SUPPORT_CONTACT_LINK, Setting::PORTAL_HEADER_STYLE];
    }

    private function clearPortalSettings(): void
    {
        foreach ($this->touchedSettings() as $name) {
            $this->db->delete('settings', ['setting' => $name]);
        }
    }

    private function loginAdmin(): void
    {
        $admin = static::getContainer()->get('doctrine')->getRepository(AdminUser::class)->find(self::ADMIN);
        $this->client->loginUser($admin);
    }

    private function saveBranding(array $values, ?UploadedFile $logo = null): void
    {
        $this->loginAdmin();
        $crawler = $this->client->request('GET', '/settings/portal');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="portal_settings"]')->form();
        foreach ($values as $field => $value) {
            if (is_bool($value)) {
                $value ? $form["portal_settings[$field]"]->tick() : $form["portal_settings[$field]"]->untick();
            } else {
                $form["portal_settings[$field]"] = $value;
            }
        }
        if ($logo) {
            $form['portal_settings[logo]']->upload($logo->getPathname());
        }
        $this->client->submit($form);
    }

    private function png(string $name = 'logo.png'): UploadedFile
    {
        $path = sys_get_temp_dir() . '/' . uniqid('portal', true) . '-' . $name;
        file_put_contents($path, base64_decode(self::PNG));

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    public function testDefaultPortal(): void
    {
        $this->clearPortalSettings();
        $crawler = $this->client->request('GET', self::PORTAL_URL);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', PortalBranding::DEFAULT_NAME);
        self::assertSelectorExists('#voucher-form input#username');
        self::assertSelectorExists('#voucher-form input#password[autocomplete="current-password"]');
        self::assertSelectorNotExists('#free-form');
        self::assertSelectorTextNotContains('.portal__footer', 'Admin');
        // GRASE's original author is not this hotspot's support contact
        self::assertSelectorTextNotContains('.portal__footer', 'Tim White');
        self::assertStringContainsString('--accent: ' . PortalBranding::DEFAULT_ACCENT, $this->client->getResponse()->getContent());
        // The portal must not load the admin bundle
        self::assertStringNotContainsString('build/app.', $this->client->getResponse()->getContent());
        $i18n = json_decode($crawler->filter('#portal-i18n')->text(), true);
        self::assertSame('{amount} left', $i18n['left']);
        self::assertSame('Show', $i18n['show']);
        self::assertSame('Hide', $i18n['hide']);
    }

    public function testNoChallengeRedirectsToPrelogin(): void
    {
        $this->client->request('GET', '/uam');
        self::assertResponseRedirects();
        self::assertStringEndsWith(':3990/prelogin', $this->client->getResponse()->headers->get('Location'));
    }

    public function testBrandingIsSavedAndShown(): void
    {
        $this->saveBranding([
            'businessName'   => 'Café <Lagos>',
            'welcomeMessage' => 'Free Wi-Fi for guests',
            'accentColour'   => '#FACC15',
            'terms'          => "Be nice.\nNo illegal use.",
            'showAdminLink'  => true,
            'supportName'    => 'Front desk',
            'supportLink'    => 'tel:+2348000000000',
        ], $this->png());
        self::assertResponseRedirects('/settings/portal');

        $this->db->delete('settings', ['setting' => Setting::AUTO_CREATE_GROUP]);
        $this->db->insert('settings', ['setting' => Setting::AUTO_CREATE_GROUP, 'value' => json_encode('1')]);
        $this->client->request('GET', self::PORTAL_URL);
        self::assertResponseIsSuccessful();
        $html = $this->client->getResponse()->getContent();
        self::assertSelectorTextContains('h1', 'Café <Lagos>');
        self::assertStringNotContainsString('<Lagos>', $html, 'business name is escaped');
        self::assertSelectorTextContains('.portal__welcome', 'Free Wi-Fi for guests');
        self::assertStringContainsString('--accent: #facc15', $html);
        // Yellow accent needs dark text
        self::assertStringContainsString('--accent-contrast: #111827', $html);
        self::assertSelectorExists('img.portal__logo[src$="/uam/logo"]');
        self::assertSelectorExists('#free-form input#accept-terms[required]');
        self::assertSelectorTextContains('.terms__text', 'No illegal use.');
        self::assertSelectorExists('.portal__footer a[href="tel:+2348000000000"]');
        self::assertSelectorTextContains('.portal__footer', 'Help: Front desk');
        self::assertSelectorTextContains('.portal__footer', 'Admin');
    }

    public function testWelcomeMessageCanReplaceTheLogo(): void
    {
        $this->saveBranding([
            'businessName'   => 'Mama Put Café',
            'welcomeMessage' => "Welcome! <b>Free</b> Wi-Fi\nAsk at the counter",
            'headerStyle'    => 'welcome',
        ], $this->png());
        self::assertResponseRedirects('/settings/portal');

        $this->client->request('GET', self::PORTAL_URL);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1.portal__headline', 'Welcome! <b>Free</b> Wi-Fi');
        self::assertStringNotContainsString('<b>Free</b>', $this->client->getResponse()->getContent(), 'welcome is escaped');
        self::assertSelectorTextContains('.portal__eyebrow', 'Mama Put Café');
        self::assertSelectorNotExists('img.portal__logo');
        self::assertSelectorNotExists('.portal__monogram');
        self::assertSelectorNotExists('.portal__welcome');

        // Back to the logo
        $this->saveBranding(['headerStyle' => 'logo']);
        $this->client->request('GET', self::PORTAL_URL);
        self::assertSelectorExists('img.portal__logo');
        self::assertSelectorTextContains('h1.portal__name', 'Mama Put Café');
        self::assertSelectorTextContains('.portal__welcome', 'Ask at the counter');
    }

    public function testWelcomeStyleNeedsAMessage(): void
    {
        $this->saveBranding(['welcomeMessage' => '', 'headerStyle' => 'welcome']);
        self::assertSelectorTextContains('body', 'Write a welcome message to show it instead of the logo.');
        self::assertNotSame(json_encode('welcome'), $this->db->fetchOne('SELECT value FROM settings WHERE setting = ?', [Setting::PORTAL_HEADER_STYLE]));
    }

    public function testLogoIsPublicAndTyped(): void
    {
        $this->saveBranding(['businessName' => 'Logo Test'], $this->png());
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/uam/logo');
        self::assertResponseIsSuccessful();
        self::assertSame('image/png', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertSame('nosniff', $this->client->getResponse()->headers->get('X-Content-Type-Options'));
    }

    public function testNoLogoIs404(): void
    {
        $this->clearPortalSettings();
        $this->client->request('GET', '/uam/logo');
        self::assertResponseStatusCodeSame(404);
    }

    public function testSvgLogoIsRejected(): void
    {
        $path = sys_get_temp_dir() . '/' . uniqid('portal', true) . '.svg';
        file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->saveBranding(['businessName' => 'SVG Test'], new UploadedFile($path, 'logo.svg', 'image/svg+xml', null, true));
        self::assertResponseIsSuccessful(); // form re-rendered with an error, not saved
        self::assertSelectorExists('.invalid-feedback, .form-error-message');
        $this->client->request('GET', '/uam/logo');
        self::assertResponseStatusCodeSame(404);
    }

    public function testInvalidColourIsRejected(): void
    {
        $this->saveBranding(['businessName' => 'Colour Test', 'accentColour' => 'red;}body{display:none']);
        self::assertResponseIsSuccessful();
        self::assertSame(false, $this->db->fetchOne(
            'SELECT value FROM settings WHERE setting = ? AND value LIKE ?',
            [Setting::PORTAL_ACCENT_COLOUR, '%display%']
        ));
    }

    public function testPreviewNeedsAdminLogin(): void
    {
        $this->client->request('GET', '/uam/preview');
        self::assertResponseRedirects();
        $this->loginAdmin();
        $this->client->request('GET', '/uam/preview');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('body[data-preview="1"]');
    }
}
