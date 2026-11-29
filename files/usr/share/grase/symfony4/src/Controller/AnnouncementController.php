<?php

namespace App\Controller;

use App\Entity\Setting;
use App\Util\Announcement;
use App\Util\SettingsUtils;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Settings > Announcement: a short message or offer on the login page
 */
#[IsGranted('ROLE_SUPERADMIN')]
class AnnouncementController extends AbstractController
{
    #[Route('/settings/announcement', name: 'grase_announcement', methods: ['GET', 'POST'])]
    public function indexAction(Request $request, SettingsUtils $settings, EntityManagerInterface $em, TranslatorInterface $translator): Response
    {
        $a = Announcement::normalise($settings->getSettingValue(Setting::PORTAL_ANNOUNCEMENT));
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('announcement', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token');
            }
            $text = trim(str_replace("\r\n", "\n", (string) $request->request->get('text')));
            $posted = [
                'enabled' => $request->request->getBoolean('enabled'),
                'text'    => $text,
                'style'   => (string) $request->request->get('style'),
                'from'    => (string) $request->request->get('from') ?: null,
                'to'      => (string) $request->request->get('to') ?: null,
            ];
            $clean = Announcement::normalise($posted);
            if (mb_strlen($text) > Announcement::MAX_LENGTH) {
                $errors[] = 'announcement.error.long';
            }
            if ($posted['enabled'] && '' === $text) {
                $errors[] = 'announcement.error.empty';
            }
            if ((null !== $posted['from'] && null === $clean['from']) || (null !== $posted['to'] && null === $clean['to'])) {
                $errors[] = 'announcement.error.date';
            } elseif (null !== $clean['from'] && null !== $clean['to'] && $clean['to'] < $clean['from']) {
                $errors[] = 'announcement.error.order';
            }
            if ([] === $errors) {
                $settings->setSettingValue(Setting::PORTAL_ANNOUNCEMENT, $clean);
                $em->flush();
                $this->addFlash('success', $translator->trans('announcement.saved'));

                return $this->redirectToRoute('grase_announcement');
            }
            $a = ['text' => $text] + $clean;
        }

        return $this->render('announcement/index.html.twig', [
            'a'      => $a,
            'state'  => Announcement::state($a),
            'errors' => $errors,
            'max'    => Announcement::MAX_LENGTH,
            'styles' => Announcement::STYLES,
        ]);
    }
}
