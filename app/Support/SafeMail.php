<?php

namespace App\Support;

use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Runs an email send without letting a mail provider problem break the action it belongs to.
 * The account, decision or request is already saved at that point, so the failure is logged and
 * the caller can tell the user to request the email again.
 */
class SafeMail
{
    public static function send(callable $send): bool
    {
        try {
            $send();

            return true;
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return false;
        }
    }
}
