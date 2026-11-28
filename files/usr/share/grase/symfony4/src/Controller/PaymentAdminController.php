<?php

namespace App\Controller;

use App\Data\PaymentPlanData;
use App\Data\PaymentSettingsData;
use App\Entity\Radius\Group;
use App\Entity\Setting;
use App\Form\Payment\PaymentPlanType;
use App\Form\Payment\PaymentSettingsType;
use App\Payment\PaymentService;
use App\Util\SettingsUtils;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Paid access for admins: payments received, plans for sale, provider keys
 */
class PaymentAdminController extends AbstractController
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly TranslatorInterface $translator,
        private readonly ManagerRegistry $doctrine,
    ) {
    }

    #[Route('/payments', name: 'grase_payments')]
    #[IsGranted('ROLE_ADMIN')]
    public function listAction(): Response
    {
        return $this->render('payments/list.html.twig', [
            'payments'  => $this->payments->recentPayments(),
            'revenue'   => $this->payments->revenue(),
            'enabled'   => $this->payments->isEnabled(),
            'gateways'  => $this->payments->gateways(),
            'planCount' => count($this->payments->plans(true)),
        ]);
    }

    #[Route('/payments/plans', name: 'grase_payment_plans')]
    #[IsGranted('ROLE_ADMIN')]
    public function plansAction(): Response
    {
        return $this->render('payments/plans.html.twig', ['plans' => $this->payments->plans()]);
    }

    #[Route('/payments/plans/new', name: 'grase_payment_plan_new')]
    #[Route('/payments/plans/{id}/edit', name: 'grase_payment_plan_edit', requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function editPlanAction(Request $request, ?int $id = null): Response
    {
        $data = new PaymentPlanData();
        if (null !== $id) {
            $plan = $this->payments->plan($id) ?? throw $this->createNotFoundException();
            $data->name = $plan['name'];
            $data->description = $plan['description'];
            $data->price = ((int) $plan['price_kobo']) / 100;
            $data->group = $this->doctrine->getRepository(Group::class)->find((int) $plan['group_id']);
            $data->active = (bool) $plan['active'];
            $data->sortOrder = (int) $plan['sort_order'];
        }
        $form = $this->createForm(PaymentPlanType::class, $data);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->payments->savePlan($id, trim((string) $data->name), $data->description, (int) round($data->price * 100), $data->group, $data->active, $data->sortOrder);
            $this->addFlash('success', $this->translator->trans('payments.plan.saved', ['name' => $data->name]));

            return $this->redirectToRoute('grase_payment_plans');
        }

        return $this->render('payments/plan_edit.html.twig', ['form' => $form, 'isNew' => null === $id]);
    }

    #[Route('/settings/payments', name: 'grase_settings_payments')]
    #[IsGranted('ROLE_SUPERADMIN')]
    public function settingsAction(Request $request, SettingsUtils $settings): Response
    {
        $data = new PaymentSettingsData();
        $data->enabled = (bool) $settings->getSettingValue(Setting::PAYMENTS_ENABLED);
        $form = $this->createForm(PaymentSettingsType::class, $data);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $settings->setSettingValue(Setting::PAYMENTS_ENABLED, $data->enabled);
            // Keys are write-only: an empty field keeps what is saved
            if ($data->removePaystack) {
                $settings->setSettingValue(Setting::PAYMENTS_PAYSTACK_SECRET, '');
            } elseif ($data->paystackSecret) {
                $settings->setSettingValue(Setting::PAYMENTS_PAYSTACK_SECRET, trim($data->paystackSecret));
            }
            if ($data->removeFlutterwave) {
                $settings->setSettingValue(Setting::PAYMENTS_FLUTTERWAVE_SECRET, '');
                $settings->setSettingValue(Setting::PAYMENTS_FLUTTERWAVE_HASH, '');
            } else {
                if ($data->flutterwaveSecret) {
                    $settings->setSettingValue(Setting::PAYMENTS_FLUTTERWAVE_SECRET, trim($data->flutterwaveSecret));
                }
                if ($data->flutterwaveHash) {
                    $settings->setSettingValue(Setting::PAYMENTS_FLUTTERWAVE_HASH, trim($data->flutterwaveHash));
                }
            }
            $this->doctrine->getManager()->flush();
            $this->addFlash('success', $this->translator->trans('grase.form.payments.saved'));

            return $this->redirectToRoute('grase_settings_payments');
        }

        $masked = static function (?string $value): ?string {
            $value = trim((string) $value);

            return '' === $value ? null : '••••' . substr($value, -4);
        };

        return $this->render('payments/settings.html.twig', [
            'form'      => $form,
            'gateways'  => $this->payments->gateways(),
            'saved'     => [
                'paystack'        => $masked($settings->getSettingValue(Setting::PAYMENTS_PAYSTACK_SECRET)),
                'flutterwave'     => $masked($settings->getSettingValue(Setting::PAYMENTS_FLUTTERWAVE_SECRET)),
                'flutterwaveHash' => $masked($settings->getSettingValue(Setting::PAYMENTS_FLUTTERWAVE_HASH)),
            ],
            'webhooks'  => [
                'paystack'    => $this->generateUrl('grase_payment_webhook', ['provider' => 'paystack'], UrlGeneratorInterface::ABSOLUTE_PATH),
                'flutterwave' => $this->generateUrl('grase_payment_webhook', ['provider' => 'flutterwave'], UrlGeneratorInterface::ABSOLUTE_PATH),
            ],
        ]);
    }
}
