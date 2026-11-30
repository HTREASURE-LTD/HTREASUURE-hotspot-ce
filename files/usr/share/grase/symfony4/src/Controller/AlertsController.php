<?php

namespace App\Controller;

use App\Alert\EmailAlerts;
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
 * Settings > Email alerts: who is told when something goes wrong, and the low-sales threshold
 */
#[IsGranted('ROLE_SUPERADMIN')]
class AlertsController extends AbstractController
{
    public function __construct(
        private readonly SettingsUtils $settings,
        private readonly EntityManagerInterface $em,
        private readonly EmailAlerts $alerts,
        private readonly SmtpMailer $mailer,
        private readonly DailyEmail $dailyEmail,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $auditLogger,
    ) {
    }

    #[Route('/settings/alerts', name: 'grase_alerts', methods: ['GET', 'POST'])]
    public function indexAction(Request $request): Response
    {
        $values = [
            'enabled' => $this->alerts->isOn(),
            'to'      => implode(', ', $this->alerts->ownRecipients()),
            'sales'   => (string) $this->alerts->salesPercent(),
        ];
        $errors = [];
        if ($request->isMethod('POST')) {
            $this->checkToken($request);
            $values = [
                'enabled' => $request->request->getBoolean('enabled'),
                'to'      => trim((string) $request->request->get('to')),
                'sales'   => trim((string) $request->request->get('sales')),
            ];
            $to = DailyEmail::parseRecipients($values['to']);
            if (null === $to) {
                $errors[] = 'daily_email.error.to';
            } elseif (count($to) > DailyEmail::MAX_RECIPIENTS) {
                $errors[] = 'daily_email.error.too_many';
            }
            if (!ctype_digit($values['sales']) || (int) $values['sales'] > 90) {
                $errors[] = 'alerts.error.sales';
            }
            if ($values['enabled'] && !$this->mailer->isConfigured()) {
                $errors[] = 'alerts.error.smtp';
            } elseif ($values['enabled'] && [] === ($to ?? []) && [] === $this->dailyEmail->recipients()) {
                $errors[] = 'alerts.error.to';
            }
            if ([] === $errors) {
                $this->settings->setSettingValue(Setting::ALERTS_ENABLED, $values['enabled']);
                $this->settings->setSettingValue(Setting::ALERTS_TO, implode(', ', $to));
                $this->settings->setSettingValue(Setting::ALERTS_SALES_PERCENT, (int) $values['sales']);
                $this->em->flush();
                $this->auditLogger->info('alerts.saved_audit', ['enabled' => $values['enabled'], 'sales' => (int) $values['sales']]);
                $this->addFlash('success', $this->translator->trans('alerts.saved'));

                return $this->redirectToRoute('grase_alerts');
            }
        }
        $now = OpeningHours::serverNow();

        return $this->render('alerts/index.html.twig', [
            'values'      => $values,
            'errors'      => $errors,
            'smtpReady'   => $this->mailer->isConfigured(),
            'recipients'  => $this->alerts->recipients(),
            'dailyTo'     => $this->dailyEmail->recipients(),
            'problems'    => $this->alerts->problems($now),
            'sales'       => $this->alerts->salesCheck($now),
            'open'        => $this->alerts->state(),
            'log'         => $this->alerts->log(),
            'maxPercent'  => 90,
        ]);
    }

    /** A sample alert with what is wrong right now, to check it arrives */
    #[Route('/settings/alerts/test', name: 'grase_alerts_test', methods: ['POST'])]
    public function testAction(Request $request): Response
    {
        $this->checkToken($request);
        $to = $this->alerts->recipients();
        $error = $this->mailer->isConfigured() ? $this->alerts->sendTest(OpeningHours::serverNow()) : 'SMTP is not set up';
        $this->auditLogger->info('alerts.test_audit', ['to' => implode(', ', $to), 'ok' => null === $error]);
        null === $error
            ? $this->addFlash('success', $this->translator->trans('alerts.test.sent', ['to' => implode(', ', $to)]))
            : $this->addFlash('danger', $this->translator->trans('alerts.test.failed', ['error' => $error]));

        return $this->redirectToRoute('grase_alerts');
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('alerts', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }
    }
}
