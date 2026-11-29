<?php

namespace App\Controller;

use App\Util\OpeningHours;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Settings > Opening hours: when the hotspot can be used
 */
#[IsGranted('ROLE_SUPERADMIN')]
class OpeningHoursController extends AbstractController
{
    #[Route('/settings/opening-hours', name: 'grase_opening_hours', methods: ['GET', 'POST'])]
    public function indexAction(Request $request, OpeningHours $openingHours, TranslatorInterface $translator): Response
    {
        $hours = $openingHours->get();
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('opening-hours', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token');
            }
            $posted = ['enabled' => $request->request->getBoolean('enabled'), 'days' => []];
            $days = $request->request->all('days');
            foreach (array_keys(OpeningHours::DAYS) as $day) {
                $d = is_array($days[$day] ?? null) ? $days[$day] : [];
                $open = !empty($d['open']);
                $from = (string) ($d['from'] ?? '');
                $to = (string) ($d['to'] ?? '');
                if ($open && (null === OpeningHours::validTime($from) || null === OpeningHours::validTime($to))) {
                    $errors[] = $translator->trans('opening_hours.error.time', ['day' => $translator->trans('opening_hours.day.' . $day)]);
                }
                $posted['days'][$day] = ['open' => $open, 'from' => $from, 'to' => $to];
            }
            if ($posted['enabled'] && [] === array_filter($posted['days'], static fn (array $d) => $d['open'])) {
                $errors[] = $translator->trans('opening_hours.error.no_day');
            }
            if ([] === $errors) {
                $openingHours->save($posted, $this->getUser()?->getUserIdentifier());
                $this->addFlash('success', $translator->trans('opening_hours.saved'));

                return $this->redirectToRoute('grase_opening_hours');
            }
            $hours = array_replace_recursive($hours, $posted);
        }

        // FreeRADIUS uses the server's clock and time zone
        $now = OpeningHours::serverNow();
        $zone = $now->getTimezone()->getName();
        $serverTime = $now->format('D H:i');

        return $this->render('opening_hours/index.html.twig', [
            'hours'      => $hours,
            'days'       => array_keys(OpeningHours::DAYS),
            'rule'       => OpeningHours::loginTime($hours),
            'errors'     => $errors,
            'serverTime' => $serverTime,
            'zone'       => $zone,
        ]);
    }
}
