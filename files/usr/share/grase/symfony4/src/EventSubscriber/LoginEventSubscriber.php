<?php

namespace App\EventSubscriber;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Writes audit log entries for admin login successes and failures.
 */
class LoginEventSubscriber implements EventSubscriberInterface
{
    /**
     * @param LoggerInterface $auditLogger Monolog "audit" channel (autowired by argument name)
     */
    public function __construct(private readonly LoggerInterface $auditLogger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'onLoginSuccess',
            LoginFailureEvent::class => 'onLoginFailure',
        ];
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $this->auditLogger->info('audit.login.interactive', [
            'user' => $event->getUser()->getUserIdentifier(),
        ]);
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $this->auditLogger->warning('audit.login.failed', [
            'user' => (string) $event->getRequest()->request->get('_username', ''),
            'ip'   => $event->getRequest()->getClientIp(),
        ]);
    }
}
