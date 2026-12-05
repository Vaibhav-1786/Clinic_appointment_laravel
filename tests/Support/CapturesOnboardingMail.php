<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Mail;

/** Reads the real rendered e-mails captured by the "array" mailer (phpunit.xml sets MAIL_MAILER=array). */
trait CapturesOnboardingMail
{
    /** @return list<\Symfony\Component\Mailer\SentMessage> */
    protected function sentMail(): array
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->all();
    }

    protected function sentTo(string $email): array
    {
        return array_values(array_filter($this->sentMail(), fn ($m) => in_array($email, array_map(fn ($a) => $a->getAddress(), $m->getOriginalMessage()->getTo()), true)));
    }

    protected function bodyOf($sent): string
    {
        $msg = $sent->getOriginalMessage();

        return html_entity_decode($msg->getHtmlBody().' '.$msg->getTextBody(), ENT_QUOTES);
    }

    /** @return array{token:string,email:string,url:string}|null */
    protected function setupLinkIn(string $body): ?array
    {
        if (! preg_match('#https?://[^\s"\'<>]+/reset-password/([A-Za-z0-9]+)\?email=([^\s"\'<>&]+)#', $body, $m)) {
            return null;
        }

        return ['token' => $m[1], 'email' => urldecode($m[2]), 'url' => $m[0]];
    }

    protected function clearMail(): void
    {
        Mail::mailer()->getSymfonyTransport()->flush();
    }
}
