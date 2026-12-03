<?php

namespace App\Controller;

use App\Payment\PaymentService;
use App\Payment\PromoCodes;
use App\Util\OpeningHours;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Payments > Promo codes: discounts customers type on the portal's pay form,
 * and how often each was used
 */
#[IsGranted('ROLE_ADMIN')]
class PromoCodeController extends AbstractController
{
    public function __construct(
        private readonly PromoCodes $promoCodes,
        private readonly PaymentService $payments,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $auditLogger,
    ) {
    }

    #[Route('/payments/promo-codes', name: 'grase_promo_codes', methods: ['GET'])]
    public function listAction(): Response
    {
        return $this->render('payments/promo_codes.html.twig', [
            'codes' => $this->promoCodes->all(),
            'now'   => OpeningHours::serverNow()->format('Y-m-d H:i:s'),
        ]);
    }

    #[Route('/payments/promo-codes/new', name: 'grase_promo_code_new', methods: ['GET', 'POST'])]
    #[Route('/payments/promo-codes/{id}/edit', name: 'grase_promo_code_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function editAction(Request $request, ?int $id = null): Response
    {
        $existing = null === $id ? null : ($this->promoCodes->get($id) ?? throw $this->createNotFoundException());
        $values = null === $existing ? [
            'code' => '', 'kind' => PromoCodes::PERCENT, 'value' => '', 'plan' => '', 'starts' => '', 'ends' => '', 'max_uses' => '', 'active' => true, 'note' => '',
        ] : [
            'code'     => $existing['code'],
            'kind'     => $existing['kind'],
            'value'    => PromoCodes::AMOUNT === $existing['kind'] ? self::naira((int) $existing['value']) : (string) $existing['value'],
            'plan'     => (string) $existing['plan_id'],
            'starts'   => self::toInput($existing['starts_at']),
            'ends'     => self::toInput($existing['ends_at']),
            'max_uses' => (string) $existing['max_uses'],
            'active'   => (bool) $existing['active'],
            'note'     => (string) $existing['note'],
        ];
        $plans = $this->payments->plans();
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('promo-code', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token');
            }
            $values = [
                'code'     => PromoCodes::normalise((string) $request->request->get('code')),
                'kind'     => (string) $request->request->get('kind'),
                'value'    => trim((string) $request->request->get('value')),
                'plan'     => (string) $request->request->get('plan'),
                'starts'   => trim((string) $request->request->get('starts')),
                'ends'     => trim((string) $request->request->get('ends')),
                'max_uses' => trim((string) $request->request->get('max_uses')),
                'active'   => $request->request->getBoolean('active'),
                'note'     => trim((string) $request->request->get('note')),
            ];
            [$data, $errors] = $this->validate($values, $id, array_column($plans, 'id'));
            if ([] === $errors) {
                $savedId = $this->promoCodes->save($id, $data);
                $this->auditLogger->info('promo.saved_audit', ['id' => $savedId, 'code' => $data['code'], 'kind' => $data['kind'], 'value' => $data['value'], 'active' => $data['active']]);
                $this->addFlash('success', $this->translator->trans('promo.saved', ['code' => $data['code']]));

                return $this->redirectToRoute('grase_promo_codes');
            }
        }

        return $this->render('payments/promo_code_edit.html.twig', [
            'values' => $values,
            'errors' => $errors,
            'isNew'  => null === $id,
            'plans'  => $plans,
            'uses'   => null === $existing ? 0 : $this->promoCodes->usesHeld($existing['code'], OpeningHours::serverNow()),
        ]);
    }

    /**
     * @return array{0: array, 1: list<string>}
     */
    private function validate(array $values, ?int $id, array $planIds): array
    {
        $errors = [];
        if (!PromoCodes::validCode($values['code'])) {
            $errors[] = 'promo.error.code';
        } elseif ($this->promoCodes->codeTaken($values['code'], $id)) {
            $errors[] = 'promo.error.code_taken';
        }
        $value = 0;
        if (PromoCodes::PERCENT === $values['kind']) {
            if (!ctype_digit($values['value']) || (int) $values['value'] < 1 || (int) $values['value'] > 90) {
                $errors[] = 'promo.error.percent';
            } else {
                $value = (int) $values['value'];
            }
        } elseif (PromoCodes::AMOUNT === $values['kind']) {
            $naira = str_replace(',', '', $values['value']);
            if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $naira) || (float) $naira <= 0) {
                $errors[] = 'promo.error.amount';
            } else {
                $value = (int) round((float) $naira * 100);
            }
        } else {
            $errors[] = 'promo.error.kind';
        }
        $planId = null;
        if ('' !== $values['plan']) {
            if (!in_array((int) $values['plan'], array_map('intval', $planIds), true)) {
                $errors[] = 'promo.error.plan';
            } else {
                $planId = (int) $values['plan'];
            }
        }
        $starts = self::fromInput($values['starts']);
        $ends = self::fromInput($values['ends']);
        if (false === $starts || false === $ends) {
            $errors[] = 'promo.error.date';
        } elseif (null !== $starts && null !== $ends && $ends <= $starts) {
            $errors[] = 'promo.error.dates_order';
        }
        $maxUses = null;
        if ('' !== $values['max_uses']) {
            if (!ctype_digit($values['max_uses']) || (int) $values['max_uses'] < 1 || (int) $values['max_uses'] > 1000000) {
                $errors[] = 'promo.error.max_uses';
            } else {
                $maxUses = (int) $values['max_uses'];
            }
        }
        if (mb_strlen($values['note']) > 255) {
            $errors[] = 'promo.error.note';
        }

        return [[
            'code'      => $values['code'],
            'kind'      => $values['kind'],
            'value'     => $value,
            'plan_id'   => $planId,
            'starts_at' => $starts ?: null,
            'ends_at'   => $ends ?: null,
            'max_uses'  => $maxUses,
            'active'    => $values['active'],
            'note'      => '' === $values['note'] ? null : $values['note'],
        ], $errors];
    }

    /** "2026-12-24T18:00" from the date picker: null when empty, false when not a date */
    private static function fromInput(string $input): string|false|null
    {
        if ('' === $input) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $input) ?: \DateTimeImmutable::createFromFormat('!Y-m-d', $input);
        if (false === $date || $date->format('Y') < 2000 || $date->format('Y') > 2100) {
            return false;
        }

        return $date->format('Y-m-d H:i:s');
    }

    private static function toInput(?string $value): string
    {
        return null === $value ? '' : (new \DateTimeImmutable($value))->format('Y-m-d\TH:i');
    }

    private static function naira(int $kobo): string
    {
        return $kobo % 100 ? number_format($kobo / 100, 2, '.', '') : (string) intdiv($kobo, 100);
    }
}
