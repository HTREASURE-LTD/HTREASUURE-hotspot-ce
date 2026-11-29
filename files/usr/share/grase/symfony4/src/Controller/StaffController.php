<?php

namespace App\Controller;

use App\Data\StaffData;
use App\Entity\Radmin\User as AdminUser;
use App\Form\Staff\StaffType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Logins to this admin interface: cashiers, viewers, admins, super admins
 */
#[Route('/staff', name: 'grase_staff')]
#[IsGranted('ROLE_SUPERADMIN')]
class StaffController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $auditLogger,
        private readonly \App\Security\TwoStep $twoStep,
    ) {
    }

    #[Route('', name: '')]
    public function listAction(): Response
    {
        $accounts = $this->em->getRepository(AdminUser::class)->findBy([], ['username' => 'ASC']);

        return $this->render('staff/list.html.twig', [
            'accounts'        => $accounts,
            'roles'           => array_flip(StaffData::ROLES),
            'twoStep'         => $this->twoStep->enabledAccounts(),
            'twoStepRequired' => $this->twoStep->isRequired(),
        ]);
    }

    /** Require two-step login for every staff account, or make it optional */
    #[Route('/two-step-required', name: '_two_step_required', methods: ['POST'])]
    public function twoStepRequiredAction(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('staff-two-step', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $required = $request->request->getBoolean('required');
        $this->twoStep->setRequired($required);
        $this->addFlash('success', $this->translator->trans($required ? 'two_step.required.on' : 'two_step.required.off'));

        return $this->redirectToRoute('grase_staff');
    }

    /** Lost phone: turn someone's two-step login off (they set it up again at the next login if required) */
    #[Route('/{username}/two-step/reset', name: '_two_step_reset', requirements: ['username' => '[A-Za-z0-9._@-]{1,50}'], methods: ['POST'])]
    public function twoStepResetAction(string $username, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('staff-two-step', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $this->repo()->find($username) ?? throw $this->createNotFoundException();
        $this->twoStep->disable($username, $this->getUser()?->getUserIdentifier());
        $this->addFlash('success', $this->translator->trans('two_step.reset', ['username' => $username]));

        return $this->redirectToRoute('grase_staff');
    }

    #[Route('/new', name: '_new')]
    public function newAction(Request $request): Response
    {
        $data = new StaffData();
        $form = $this->createForm(StaffType::class, $data, ['is_new' => true]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if (null !== $this->repo()->find((string) $data->username)) {
                $form->get('username')->addError(new FormError($this->translator->trans('staff.username.taken')));
            } else {
                $account = (new AdminUser())->setUsername((string) $data->username)->setRole($data->role);
                $account->setPassword($this->hasher->hashPassword($account, (string) $data->password));
                $this->em->persist($account);
                $this->em->flush();
                $this->auditLogger->info('staff.created', ['username' => $data->username, 'role' => $data->role]);
                $this->addFlash('success', $this->translator->trans('staff.saved', ['username' => $data->username]));

                return $this->redirectToRoute('grase_staff');
            }
        }

        return $this->render('staff/edit.html.twig', ['form' => $form, 'account' => null]);
    }

    #[Route('/{username}/edit', name: '_edit', requirements: ['username' => '[A-Za-z0-9._@-]{1,50}'])]
    public function editAction(string $username, Request $request): Response
    {
        $account = $this->repo()->find($username) ?? throw $this->createNotFoundException();
        $data = new StaffData();
        $data->username = $account->getUsername();
        $data->role = $account->getRole();
        $form = $this->createForm(StaffType::class, $data, ['is_new' => false]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $error = $this->roleChangeError($account, (string) $data->role);
            if (null !== $error) {
                $form->get('role')->addError(new FormError($error));
            } else {
                $changes = [];
                if ($data->role !== $account->getRole()) {
                    $changes['role'] = [$account->getRole(), $data->role];
                    $account->setRole($data->role);
                }
                if ($data->password) {
                    // A new password also ends that account's open admin sessions
                    $account->setPassword($this->hasher->hashPassword($account, $data->password));
                    $changes['password'] = 'changed';
                }
                $this->em->flush();
                if ($changes) {
                    $this->auditLogger->info('staff.updated', ['username' => $username, 'changes' => $changes]);
                }
                $this->addFlash('success', $this->translator->trans('staff.saved', ['username' => $username]));

                return $this->redirectToRoute('grase_staff');
            }
        }

        return $this->render('staff/edit.html.twig', ['form' => $form, 'account' => $account]);
    }

    #[Route('/{username}/delete', name: '_delete', requirements: ['username' => '[A-Za-z0-9._@-]{1,50}'], methods: ['POST'])]
    public function deleteAction(string $username, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('staff-delete-' . $username, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $account = $this->repo()->find($username) ?? throw $this->createNotFoundException();
        $error = $this->roleChangeError($account, null);
        if (null !== $error) {
            $this->addFlash('danger', $error);
        } else {
            $this->em->remove($account);
            $this->em->flush();
            $this->twoStep->disable($username, $this->getUser()?->getUserIdentifier());
            $this->auditLogger->info('staff.deleted.audit', ['username' => $username]);
            $this->addFlash('success', $this->translator->trans('staff.deleted', ['username' => $username]));
        }

        return $this->redirectToRoute('grase_staff');
    }

    /**
     * Refuse changes that would lock everyone out: you cannot demote or delete
     * yourself, and one super admin must always remain. $newRole null = delete.
     */
    private function roleChangeError(AdminUser $account, ?string $newRole): ?string
    {
        if ($newRole === $account->getRole()) {
            return null;
        }
        if ($account->getUsername() === $this->getUser()?->getUserIdentifier()) {
            return $this->translator->trans(null === $newRole ? 'staff.error.delete_self' : 'staff.error.demote_self');
        }
        if ('ROLE_SUPERADMIN' === $account->getRole()
            && 1 >= $this->repo()->count(['role' => 'ROLE_SUPERADMIN'])) {
            return $this->translator->trans('staff.error.last_superadmin');
        }

        return null;
    }

    private function repo(): \Doctrine\ORM\EntityRepository
    {
        return $this->em->getRepository(AdminUser::class);
    }
}
