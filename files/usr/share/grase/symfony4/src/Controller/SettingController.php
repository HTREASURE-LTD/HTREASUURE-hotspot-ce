<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Data\NetworkSettingsData;
use App\Data\PortalSettingsData;
use App\Form\PortalSettingsType;
use App\Util\PortalBranding;
use App\Entity\Setting;
use App\Form\NetworkSettings;
use App\Form\SettingType;
use App\Util\SettingsUtils;
use App\Util\SystemUtils;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Settings routes
 */
#[Route('/settings', name: 'grase_settings_')]
class SettingController extends AbstractController
{
    /**
     * @var SettingsUtils
     */
    private $settingsUtils;

    /** @var SystemUtils */
    private $systemUtils;
    /**
     * @var TranslatorInterface
     */
    private $translator;

    /**
     * @param SettingsUtils       $settingsUtils
     * @param TranslatorInterface $translator
     */
    public function __construct(SettingsUtils $settingsUtils, TranslatorInterface $translator, private readonly ManagerRegistry $doctrine)
    {
        $this->settingsUtils = $settingsUtils;
        $this->systemUtils = new SystemUtils();
        $this->translator = $translator;
    }

    /**
     *@param Request $request
     *@return Response
     */
    #[Route('/network', name: 'network')]
    #[IsGranted('ROLE_SUPERADMIN')]
    public function networkSettingsAction(Request $request)
    {
        $networkSettingsData = new NetworkSettingsData($this->settingsUtils);
        $form = $this->createForm(NetworkSettings::class, $networkSettingsData, [
            'lan_nics' => $this->systemUtils->getPotentialLanNetworkInterfaces(),
            'wan_nics' => $this->systemUtils->getPotentialWanNetworkInterfaces(),
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Update network data
            $networkSettingsData->save();

            $this->addFlash(
                'success',
                $this->translator->trans(
                    'grase.network-settings.save_success'
                )
            );

            return $this->redirectToRoute('grase_settings_network');
        }

        return $this->render(
            'network_settings.html.twig',
            [
                'networkSettingsForm' => $form->createView(),
            ]
        );
    }

    /**
     * Captive portal branding: name, welcome text, colour, logo, terms
     */
    #[Route('/portal', name: 'portal')]
    #[IsGranted('ROLE_SUPERADMIN')]
    public function portalSettingsAction(Request $request, PortalBranding $branding): Response
    {
        $data = PortalSettingsData::load($this->settingsUtils, $branding);
        $form = $this->createForm(PortalSettingsType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data->save($branding);
            $this->addFlash('success', $this->translator->trans('grase.form.portal.saved'));

            return $this->redirectToRoute('grase_settings_portal');
        }

        return $this->render('portal_settings.html.twig', [
            'portalSettingsForm' => $form->createView(),
            'portal'             => $branding->forPortal(),
        ]);
    }

    /**
     * Show all the settings in a table so we can see the "hidden" settings.
     *@return Response
     */
    #[Route('/advanced', name: 'advanced')]
    #[IsGranted('ROLE_SUPERADMIN')]
    public function advancedSettingsAction()
    {
        $this->denyAccessUnlessGranted('ROLE_SUPERADMIN');

        return $this->render('advancedSettings.html.twig');
    }

    /**
     * Settings list for the advanced settings table (replaces the API Platform
     * collection endpoint). Values are HTML-escaped because DataTables renders
     * cell data as HTML.
     */
    #[Route('/advanced/data', name: 'advanced_data', methods: ['GET'])]
    #[IsGranted('ROLE_SUPERADMIN')]
    public function advancedSettingsDataAction(): JsonResponse
    {
        $settings = $this->doctrine->getRepository(Setting::class)->findBy([], ['name' => 'ASC']);

        return new JsonResponse(array_map(static fn (Setting $setting) => [
            'name'  => htmlspecialchars((string) $setting->getName(), ENT_QUOTES, 'UTF-8'),
            // Payment keys are never shown here; they are set in Settings > Payments
            'value' => Setting::isSecret((string) $setting->getName())
                ? '(hidden)'
                : htmlspecialchars((string) $setting->getRawValue(), ENT_QUOTES, 'UTF-8'),
        ], $settings));
    }

    /**
     * "Advanced" edit any setting
     *@param Setting $setting
     * @param Request $request
     *@return RedirectResponse|Response
     */
    #[Route('/advanced/{setting}/edit', name: 'advanced_edit', options: ['expose' => true])]
    #[IsGranted('ROLE_SUPERADMIN')]
    public function editAdvancedSettingAction(Setting $setting, Request $request)
    {
        $this->denyAccessUnlessGranted('ROLE_SUPERADMIN');
        if (Setting::isSecret((string) $setting->getName())) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(SettingType::class, $setting);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $setting = $form->getData();

            $em = $this->doctrine->getManager();
            $em->persist($setting);
            $em->flush();

            $this->addFlash(
                'success',
                $this->translator->trans(
                    'grase.advancedSettings.edit.save_success.%setting%',
                    ['%setting%' => $setting->getName()]
                )
            );

            return $this->redirectToRoute('grase_settings_advanced');
        }

        return $this->render(
            'editAdvancedSetting.html.twig',
            [
                'settingForm' => $form->createView(),
            ]
        );
    }
}
