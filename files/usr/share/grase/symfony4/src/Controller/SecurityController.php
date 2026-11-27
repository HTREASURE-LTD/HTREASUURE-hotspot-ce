<?php

namespace App\Controller;

use App\Command\GraseFirstRunCommand;
use App\Entity\Setting;
use App\Util\SettingsUtils;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    /**
     * Displays the login form. The security layer processes the submission.
     */
    #[Route('/login', name: '_grase_login')]
    public function loginAction(AuthenticationUtils $authenticationUtils, SettingsUtils $settingsUtils): Response
    {
        $firstRunWizardVersion = $settingsUtils->getSettingValue(Setting::FIRST_RUN_WIZARD_VERSION);

        return $this->render(
            'login.html.twig',
            [
                'last_username'        => $authenticationUtils->getLastUsername(),
                'error'                => $authenticationUtils->getLastAuthenticationError(),
                'firstRunWizardNeeded' => $firstRunWizardVersion < GraseFirstRunCommand::WIZARD_VERSION,
            ]
        );
    }

    #[Route('/login_check', name: '_grase_security_check')]
    public function securityCheckAction(): never
    {
        throw new \LogicException('Intercepted by the form_login authenticator.');
    }

    #[Route('/logout', name: '_grase_logout')]
    public function logoutAction(): never
    {
        throw new \LogicException('Intercepted by the logout key on the firewall.');
    }
}
