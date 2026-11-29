<?php

namespace App\Controller;

use App\Util\VoucherBalance;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Portal "Check what's left": a customer types a voucher and sees its remaining
 * time, data and expiry without logging in. Public, CSRF-protected and rate
 * limited per client IP (it confirms a password, so it must not be guessable).
 */
class BalanceController extends AbstractController
{
    #[Route('/uam/balance', name: 'grase_uam_balance', methods: ['POST'])]
    public function balanceAction(
        Request $request,
        VoucherBalance $balance,
        #[Autowire(service: 'limiter.portal_balance')] RateLimiterFactory $limiter,
    ): JsonResponse {
        $headers = ['Cache-Control' => 'no-store'];
        if (!$this->isCsrfTokenValid('portal-balance', (string) $request->request->get('_token'))) {
            return $this->json(['ok' => false, 'error' => 'error_server'], 400, $headers);
        }
        if (!$limiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
            return $this->json(['ok' => false, 'error' => 'balance_too_many'], 429, $headers);
        }
        $result = $balance->check((string) $request->request->get('username'), (string) $request->request->get('password'));
        if (null === $result) {
            return $this->json(['ok' => false, 'error' => 'balance_wrong'], 200, $headers);
        }

        return $this->json(['ok' => true] + $result, 200, $headers);
    }
}
