<?php

declare(strict_types=1);

namespace App\Auth;

use App\Dto\Request\ForgotPasswordRequest;
use App\Dto\Request\ResetPasswordRequest;
use App\Entity\PasswordResetToken;
use App\Entity\User;
use App\Http\ApiException;
use App\Repository\PasswordResetTokenRepository;
use App\Repository\UserRepository;
use App\Security\AccessTokens;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Elfelejtett jelszó – a Laravel PasswordBroker átirata, ugyanazzal a táblával (password_reset_tokens:
 * e-mail, bcrypt-elt token, létrehozás ideje), így az átállás előtt kiküldött linkek is működnek.
 */
final class PasswordResets
{
    public const SENT = 'sent';
    public const INVALID_USER = 'invalid_user';
    public const THROTTLED = 'throttled';
    public const RESET = 'reset';
    public const INVALID_TOKEN = 'invalid_token';

    /** A link érvényessége (auth.passwords.users.expire). */
    public const EXPIRE_MINUTES = 60;
    /** Ennyi időnként kérhető új link (auth.passwords.users.throttle). */
    private const THROTTLE_SECONDS = 60;
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordResetTokenRepository $resetTokens,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly AccessTokens $accessTokens,
        private readonly ClockInterface $clock,
        private readonly MailerInterface $mailer,
        #[Autowire('%app.name%')] private readonly string $appName,
        #[Autowire('%app.frontend_url%')] private readonly string $frontendUrl,
        #[Autowire('%app.mail_from_address%')] private readonly string $fromAddress,
    ) {
    }

    /** Elfelejtett jelszó: a link kiküldése. Ismeretlen e-mailre is ugyanaz a válasz (ne lehessen kipróbálni, hogy regisztrált-e). */
    public function forgotPassword(ForgotPasswordRequest $dto): string
    {
        if ($this->sendLink((string) $dto->email) === self::THROTTLED) {
            throw ApiException::field('email', AuthMessages::RESET_THROTTLED, 429);
        }

        return AuthMessages::RESET_LINK_SENT;
    }

    /** Új jelszó beállítása a levélben kapott tokennel. */
    public function resetPassword(ResetPasswordRequest $dto): string
    {
        return match ($this->reset((string) $dto->email, (string) $dto->token, (string) $dto->password)) {
            self::RESET => AuthMessages::PASSWORD_RESET,
            self::INVALID_USER => throw ApiException::field('email', AuthMessages::RESET_INVALID_USER),
            default => throw ApiException::field('email', AuthMessages::RESET_INVALID_TOKEN),
        };
    }

    /** @param string|null $invitedTo ha meg van adva (a vállalkozás neve), a levél meghívó: az alkalmazott itt állítja be az első jelszavát */
    public function sendLink(string $email, ?string $invitedTo = null): string
    {
        $user = $this->users->findOneByEmail($email);
        if ($user === null) {
            return self::INVALID_USER;
        }

        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        $existing = $this->resetTokens->find($user->getEmail());
        if ($existing !== null && $existing->getCreatedAt() !== null
            && $existing->getCreatedAt()->getTimestamp() + self::THROTTLE_SECONDS > $now->getTimestamp()) {
            return self::THROTTLED;
        }

        $token = bin2hex(random_bytes(32));
        $hash = password_hash($token, PASSWORD_BCRYPT);
        if ($existing !== null) {
            $existing->replaceToken($hash, $now);
        } else {
            $this->em->persist(new PasswordResetToken($user->getEmail(), $hash, $now));
        }
        $this->em->flush();

        $this->sendEmail($user, $token, $invitedTo);

        return self::SENT;
    }

    public function reset(string $email, string $token, string $password): string
    {
        $user = $this->users->findOneByEmail($email);
        if ($user === null) {
            return self::INVALID_USER;
        }

        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        $record = $this->resetTokens->find($user->getEmail());
        if ($record === null
            || $record->getCreatedAt() === null
            || $record->getCreatedAt()->getTimestamp() + self::EXPIRE_MINUTES * 60 < $now->getTimestamp()
            || !password_verify($token, $record->getToken())) {
            return self::INVALID_TOKEN;
        }

        $user->setPassword($this->hasher->hashPassword($user, $password));
        // Új remember_token: a meglévő webes bejelentkezések is megszűnnek (ld. User::stamp).
        $user->setRememberToken($this->randomString(60));
        $user->setUpdatedAt($now);
        $this->em->remove($record);
        $this->em->flush();

        // Jelszócsere után a többi készülék se maradjon bejelentkezve.
        $this->accessTokens->deleteForUser((int) $user->getId());

        return self::RESET;
    }

    /** A link a frontend /reset-password/{token} oldalára mutat, onnan jön vissza a token. */
    public function resetUrl(string $token, string $email, bool $invite): string
    {
        $query = ['email' => $email] + ($invite ? ['invite' => 1] : []);

        return rtrim($this->frontendUrl, '/') . '/reset-password/' . rawurlencode($token) . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private function sendEmail(User $user, string $token, ?string $invitedTo): void
    {
        $context = [
            'url' => $this->resetUrl($token, $user->getEmail(), $invitedTo !== null),
            'name' => $user->getName(),
            'expireMinutes' => self::EXPIRE_MINUTES,
            'appName' => $this->appName,
        ];

        if ($invitedTo !== null) {
            $email = (new TemplatedEmail())
                ->subject(sprintf('Meghívó a(z) %s csapatába – %s', $invitedTo, $this->appName))
                ->htmlTemplate('emails/staff-invite.html.twig')
                ->context($context + ['businessName' => $invitedTo]);
        } else {
            $email = (new TemplatedEmail())
                ->subject(sprintf('Jelszó visszaállítása – %s', $this->appName))
                ->htmlTemplate('emails/reset-password.html.twig')
                ->context($context);
        }

        $this->mailer->send($email
            ->from(new Address($this->fromAddress, $this->appName))
            ->to(new Address($user->getEmail(), $user->getName())));
    }

    private function randomString(int $length): string
    {
        $text = '';
        for ($i = 0; $i < $length; ++$i) {
            $text .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $text;
    }
}
