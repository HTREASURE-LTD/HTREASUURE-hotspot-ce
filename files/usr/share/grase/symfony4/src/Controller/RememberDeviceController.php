<?php

namespace App\Controller;

use App\Util\RememberedDevices;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Portal endpoints for "Remember this device". Public (customers are not
 * logged in to the hotspot); the device is always identified by CoovaChilli
 * from the request's IP address.
 */
#[Route('/uam/device', name: 'grase_uam_device')]
class RememberDeviceController extends AbstractController
{
    public function __construct(private readonly RememberedDevices $devices)
    {
    }

    /** Credentials for a remembered device, for CoovaChilli's current challenge */
    #[Route('/login', name: '_login', methods: ['POST'])]
    public function loginAction(Request $request): JsonResponse
    {
        if (!$this->validToken($request)) {
            return $this->json(['success' => false], 400);
        }
        $login = $this->devices->loginFor((string) $request->getClientIp(), (string) $request->request->get('challenge'));

        return $this->json(null === $login ? ['success' => false] : ['success' => true] + $login, 200, ['Cache-Control' => 'no-store']);
    }

    /** Remember this device for the voucher it is logged in with */
    #[Route('/remember', name: '_remember', methods: ['POST'])]
    public function rememberAction(Request $request): JsonResponse
    {
        if (!$this->validToken($request)) {
            return $this->json(['success' => false], 400);
        }

        return $this->json(['success' => $this->devices->remember((string) $request->getClientIp())]);
    }

    #[Route('/forget', name: '_forget', methods: ['POST'])]
    public function forgetAction(Request $request): JsonResponse
    {
        if (!$this->validToken($request)) {
            return $this->json(['success' => false], 400);
        }

        return $this->json(['success' => $this->devices->forget((string) $request->getClientIp())]);
    }

    private function validToken(Request $request): bool
    {
        return $this->isCsrfTokenValid('portal-device', (string) $request->request->get('_token'));
    }
}
