<?php

namespace App\Controller;

use App\Entity\Setting;
use App\Mail\SmtpMailer;
use App\Report\DailyEmail;
use App\Util\OpeningHours;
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
 * Settings > Daily email: who gets the evening sales summary, when, and the SMTP server
 */
#[IsGranted('ROLE_SUPERADMIN')]
class DailyEmailController extends AbstractController
{
    public function __construct(
        private readonly SettingsUtils $settings,
        private readonly EntityManagerInterface $em,
        private readonly SmtpMailer $mailer,
        private readonly DailyEmail $dailyEmail,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $auditLogger,
    ) {
    }

    #[Route('/settings/daily-email', name: 'grase_daily_email', methods: ['GET', 'POST'])]
    public function indexAction(Request $request): Response
    {
        $smtp = $this->mailer->config();
        $values = [
            'enabled'  => (bool) $this->settings->getSettingValue(Setting::DAILY_EMAIL_ENABLED),
            'to'       => implode(', ', $this->dailyEmail->recipients()),
            'time'     => $this->dailyEmail->sendTime(),
            'host'     => $smtp['host'],
            'port'     => (string) $smtp['port'],
            'security' => $smtp['security'],
            'user'     => $smtp['user'],
            'from'     => $smtp['from'],
        ];
        $errors = [];
        if ($request->isMethod('POST')) {
            $this->checkToken($request);
            foreach (array_keys($values) as $field) {
                $values[$field] = 'enabled' === $field ? $request->request->getBoolean('enabled') : trim((string) $request->request->get($field));
            }
            $password = (string) $request->request->get('password');
            $removePassword = $request->request->getBoolean('remove_password');

            $to = DailyEmail::parseRecipients($values['to']);
            if (null === $to) {
                $errors[] = 'daily_email.error.to';
            } elseif (count($to) > DailyEmail::MAX_RECIPIENTS) {
                $errors[] = 'daily_email.error.too_many';
            }
            if (null === OpeningHours::validTime($values['time'])) {
                $errors[] = 'daily_email.error.time';
            }
            if ('' !== $values['host'] && !SmtpMailer::validHost($values['host'])) {
                $errors[] = 'daily_email.error.host';
            }
            if (!in_array($values['security'], SmtpMailer::SECURITY, true)) {
                $errors[] = 'daily_email.error.security';
            }
            if ('' !== $values['port'] && (!ctype_digit($values['port']) || (int) $values['port'] < 1 || (int) $values['port'] > 65535)) {
                $errors[] = 'daily_email.error.port';
            }
            if ('' !== $values['from'] && false === filter_var($values['from'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'daily_email.error.from';
            }
            if (mb_strlen($values['user']) > 200 || mb_strlen($password) > 200) {
                $errors[] = 'daily_email.error.login';
            }
            if ($values['enabled'] && ([] === ($to ?? []) || '' === $values['host'] || '' === $values['from'])) {
                $errors[] = 'daily_email.error.incomplete';
            }
            if ([] === $errors) {
                $this->settings->setSettingValue(Setting::DAILY_EMAIL_ENABLED, $values['enabled']);
                $this->settings->setSettingValue(Setting::DAILY_EMAIL_TO, implode(', ', $to));
                $this->settings->setSettingValue(Setting::DAILY_EMAIL_TIME, $values['time']);
                $this->settings->setSettingValue(Setting::SMTP_HOST, strtolower($values['host']));
                $this->settings->setSettingValue(Setting::SMTP_PORT, '' === $values['port'] ? null : (int) $values['port']);
                $this->settings->setSettingValue(Setting::SMTP_SECURITY, $values['security']);
                $this->settings->setSettingValue(Setting::SMTP_USER, $values['user']);
                $this->settings->setSettingValue(Setting::SMTP_FROM, strtolower($values['from']));
                // The password is write-only: an empty field keeps what is saved
                if ($removePassword) {
                    $this->settings->setSettingValue(Setting::SMTP_PASSWORD, '');
                } elseif ('' !== $password) {
                    $this->settings->setSettingValue(Setting::SMTP_PASSWORD, $password);
                }
                $this->em->flush();
                $this->addFlash('success', $this->translator->trans('daily_email.saved'));

                return $this->redirectToRoute('grase_daily_email');
            }
        }
        $now = OpeningHours::serverNow();

        return $this->render('daily_email/index.html.twig', [
            'values'      => $values,
            'errors'      => $errors,
            'hasPassword' => '' !== $smtp['password'],
            'configured'  => $this->mailer->isConfigured() && [] !== $this->dailyEmail->recipients(),
            'lastSent'    => $this->dailyEmail->lastSent(),
            'security'    => SmtpMailer::SECURITY,
            'ports'       => SmtpMailer::DEFAULT_PORTS,
            'serverTime'  => $now->format('D H:i'),
            'zone'        => $now->getTimezone()->getName(),
        ]);
    }

    /** Send today's summary now (does not count as today's email) */
    #[Route('/settings/daily-email/test', name: 'grase_daily_email_test', methods: ['POST'])]
    public function testAction(Request $request): Response
    {
        $this->checkToken($request);
        $to = $this->dailyEmail->recipients();
        $error = $this->dailyEmail->send(OpeningHours::serverNow());
        $this->auditLogger->info('daily_email.test_audit', ['to' => implode(', ', $to), 'ok' => null === $error]);
        null === $error
            ? $this->addFlash('success', $this->translator->trans('daily_email.test.sent', ['to' => implode(', ', $to)]))
            : $this->addFlash('danger', $this->translator->trans('daily_email.test.failed', ['error' => $error]));

        return $this->redirectToRoute('grase_daily_email');
    }

    /** What the email looks like, with today's figures */
    #[Route('/settings/daily-email/preview', name: 'grase_daily_email_preview', methods: ['GET'])]
    public function previewAction(): Response
    {
        $response = new Response($this->dailyEmail->render(OpeningHours::serverNow())['html']);
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'");

        return $response;
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('daily-email', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }
    }
}
