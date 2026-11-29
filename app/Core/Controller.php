<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    /** @param array<string,mixed> $data */
    protected function view(string $view, array $data = [], int $status = 200): Response
    {
        return Response::html(View::render($view, $data), $status);
    }

    protected function redirect(string $url): Response
    {
        return Response::redirect($url);
    }

    protected function orgId(): int
    {
        return Auth::orgId();
    }

    protected function actor(): Actor
    {
        return Auth::actor();
    }

    protected function ok(string $message): void
    {
        Session::flash('ok', $message);
    }

    /** Show something once, prominently, on the page the person lands on: a key they must copy now. */
    protected function reveal(string $title, string $label, string $value, string $note): void
    {
        Session::reveal(['title' => $title, 'label' => $label, 'value' => $value, 'note' => $note]);
    }

    /**
     * Get a new invitation to its owner: by email when email is set up, otherwise (or if the mail server refuses it) as a link
     * shown once for the person at the screen to pass on.
     */
    protected function deliverInvite(string $email, string $token, string $title = 'Invitation link for their login'): void
    {
        $email = strtolower(trim($email));
        $set = Mailer::configured();
        if ($set && \App\Modules\Identity\AccountMail::invite($this->orgId(), $email, $token)) {
            $this->ok('We emailed an invitation to ' . $email . '. The link in it works once and lasts 7 days.');
            return;
        }
        $this->reveal($title, 'Invitation link', Config::appUrl() . '/invite/' . $token,
            ($set ? 'We could not email it (Admin › Email shows why), so send this link to them yourself.' : 'Send this link to them yourself: email is not set up here.')
            . ' It works once and lasts 7 days. Opening it lets them choose a password.');
    }

    protected function fail(string $message): void
    {
        Session::flash('error', $message);
    }

    /** Only same-site paths, so a crafted "next" cannot send someone elsewhere. */
    protected function safeNext(string $next, string $fallback = '/'): string
    {
        return (preg_match('#^/[A-Za-z0-9/_\-.?=&%]*$#', $next) && !str_starts_with($next, '//')) ? $next : $fallback;
    }
}
