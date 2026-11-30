<?php

namespace App\Controller;

use App\Entity\Setting;
use App\Sms\TermiiSms;
use App\Util\PortalBranding;
use App\Util\SettingsUtils;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Settings > SMS: Termii account for sending vouchers by SMS after payment
 */
#[IsGranted('ROLE_SUPERADMIN')]
class SmsSettingsController extends AbstractController
{
    public function __construct(
        private readonly SettingsUtils $settings,
        private readonly EntityManagerInterface $em,
        private readonly TermiiSms $termii,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $auditLogger,
    ) {
    }

    #[Route('/settings/sms', name: 'grase_settings_sms', methods: ['GET', 'POST'])]
    public function indexAction(Request $request): Response
    {
        $errors = [];
        $values = [
            'enabled' => (bool) $this->settings->getSettingValue(Setting::SMS_ENABLED),
            'sender'  => $this->termii->sender(),
            'channel'  => $this->termii->channel(),
            'url'      => $this->termii->baseUrl(),
            'delivery' => $this->termii->delivery(),
            'whatsapp' => $this->termii->whatsappFrom(),
        ];
        if ($request->isMethod('POST')) {
            $this->checkToken($request);
            $values = [
                'enabled' => $request->request->getBoolean('enabled'),
                'sender'  => trim((string) $request->request->get('sender')),
                'channel'  => (string) $request->request->get('channel'),
                'url'      => trim((string) $request->request->get('url')),
                'delivery' => (string) $request->request->get('delivery', 'sms'),
                'whatsapp' => trim((string) $request->request->get('whatsapp')),
            ];
            $key = trim((string) $request->request->get('key'));
            $removeKey = $request->request->getBoolean('remove_key');
            if ('' !== $values['sender'] && !TermiiSms::validSender($values['sender'])) {
                $errors[] = 'sms.error.sender';
            }
            if (!in_array($values['channel'], TermiiSms::CHANNELS, true)) {
                $errors[] = 'sms.error.channel';
            }
            if (!in_array($values['delivery'], TermiiSms::DELIVERY, true)) {
                $errors[] = 'sms.error.delivery';
            }
            if ('' !== $values['whatsapp'] && !TermiiSms::validDevice($values['whatsapp'])) {
                $errors[] = 'sms.error.whatsapp';
            }
            $url = TermiiSms::validUrl('' === $values['url'] ? TermiiSms::DEFAULT_URL : $values['url']);
            if (null === $url) {
                $errors[] = 'sms.error.url';
            }
            if ('' !== $key && (mb_strlen($key) > 200 || 1 !== preg_match('/^[\x21-\x7E]+$/', $key))) {
                $errors[] = 'sms.error.key';
            }
            $hasKey = !$removeKey && ('' !== $key || '' !== $this->termii->key());
            if ($values['enabled'] && (!$hasKey || ('whatsapp' !== $values['delivery'] && '' === $values['sender']))) {
                $errors[] = 'sms.error.incomplete';
            }
            if ($values['enabled'] && 'sms' !== $values['delivery'] && '' === $values['whatsapp']) {
                $errors[] = 'sms.error.whatsapp_missing';
            }
            if ([] === $errors) {
                $this->settings->setSettingValue(Setting::SMS_ENABLED, $values['enabled']);
                $this->settings->setSettingValue(Setting::SMS_TERMII_SENDER, $values['sender']);
                $this->settings->setSettingValue(Setting::SMS_TERMII_CHANNEL, $values['channel']);
                $this->settings->setSettingValue(Setting::SMS_TERMII_URL, $url);
                $this->settings->setSettingValue(Setting::SMS_DELIVERY, $values['delivery']);
                $this->settings->setSettingValue(Setting::SMS_WHATSAPP_FROM, $values['whatsapp']);
                // The key is write-only: an empty field keeps what is saved
                if ($removeKey) {
                    $this->settings->setSettingValue(Setting::SMS_TERMII_KEY, '');
                } elseif ('' !== $key) {
                    $this->settings->setSettingValue(Setting::SMS_TERMII_KEY, $key);
                }
                $this->em->flush();
                $this->addFlash('success', $this->translator->trans('sms.saved'));

                return $this->redirectToRoute('grase_settings_sms');
            }
        }
        $key = $this->termii->key();

        return $this->render('sms/index.html.twig', [
            'values'     => $values,
            'errors'     => $errors,
            'savedKey'   => '' === $key ? null : '••••' . substr($key, -4),
            'configured' => $this->termii->isConfigured(),
            'channels'   => TermiiSms::CHANNELS,
            'deliveries' => TermiiSms::DELIVERY,
            'defaultUrl' => TermiiSms::DEFAULT_URL,
        ]);
    }

    #[Route('/settings/sms/test', name: 'grase_settings_sms_test', methods: ['POST'])]
    public function testAction(Request $request, PortalBranding $branding): Response
    {
        $this->checkToken($request);
        $phone = TermiiSms::normalisePhone((string) $request->request->get('phone'));
        if (null === $phone) {
            $this->addFlash('danger', $this->translator->trans('sms.error.phone'));
        } else {
            $result = $this->termii->sendAll($phone, $this->translator->trans('sms.test.text', ['name' => mb_substr($branding->forPortal()['name'], 0, 40)]));
            $this->auditLogger->info('sms.test_audit', ['phone' => TermiiSms::maskPhone($phone), 'ok' => $result['ok'], 'sent' => implode(',', $result['sent'])]);
            $this->addFlash(
                $result['ok'] ? 'success' : 'danger',
                $result['ok'] ? $this->translator->trans('sms.test.sent', ['phone' => TermiiSms::maskPhone($phone)])
                    : $this->translator->trans('sms.test.failed', ['error' => $result['message']])
            );
        }

        return $this->redirectToRoute('grase_settings_sms');
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('sms-settings', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }
    }
}
