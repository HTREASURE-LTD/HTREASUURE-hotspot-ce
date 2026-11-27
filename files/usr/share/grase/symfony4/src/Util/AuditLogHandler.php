<?php

namespace App\Util;

use App\Entity\AuditLog;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\LogRecord;

/**
 * Class AuditLogHandler
 * Shamelessly copied from https://nehalist.io/logging-events-to-database-in-symfony/
 */
class AuditLogHandler extends AbstractProcessingHandler
{
    /**
     * @var EntityManagerInterface
     */
    protected $em;

    /**
     * MonologDBHandler constructor.
     *
     * @param EntityManagerInterface $em
     */
    public function __construct(EntityManagerInterface $em)
    {
        parent::__construct();
        $this->em = $em;
    }

    /**
     * Called when writing to our database
     */
    protected function write(LogRecord $record): void
    {
        $logEntry = new AuditLog();
        $logEntry->setMessage($record->message);
        $logEntry->setLevel($record->level->value);
        $logEntry->setLevelName($record->level->getName());
        $logEntry->setExtra($record->extra);
        $logEntry->setContext($record->context);

        // TODO detect difference between CLI and CRON
        if (!empty($record->extra['token']['user_identifier'])) {
            $logEntry->setUsername($record->extra['token']['user_identifier']);
        } elseif (!empty($record->extra['token']['username'])) {
            $logEntry->setUsername($record->extra['token']['username']);
        } elseif (!empty($record->extra['command'])) {
            $logEntry->setUsername('CLI');
        }

        $this->em->persist($logEntry);
        $this->em->flush();
    }
}
