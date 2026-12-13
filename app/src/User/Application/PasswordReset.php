<?php

declare(strict_types=1);

namespace App\User\Application;

use App\Seo\Application\Public\SiteUrls;
use App\Settings\Application\SiteSettingsService;
use App\Shared\Application\Security\AccessTokenGenerator;
use App\Shared\Application\Security\PasswordHasher;
use App\Shared\Application\Security\SignInThrottle;
use App\Shared\Application\Transaction\TransactionManager;
use App\Shared\Domain\Locale;
use App\User\Domain\Exception\InvalidPasswordResetToken;
use App\User\Domain\Model\UserPasswordResetToken;
use App\User\Domain\UserAccessTokenRepository;
use App\User\Domain\UserPasswordResetTokenRepository;
use App\User\Domain\UserRepository;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Password reset of a site user by a one-time link sent by e-mail (T-084).
 *
 * Requesting a link never tells whether the e-mail belongs to anybody: an unknown e-mail, an administrator's one,
 * a blocked user and a missing site URL end silently, only an active user gets the e-mail.
 * The token is created by the queue worker (sendLink), so the plain token exists only in the e-mail.
 */
final readonly class PasswordReset
{
    private \DateInterval $tokenTtl;

    private Locale $mainLocale;

    public function __construct(
        private UserRepository $users,
        private UserPasswordResetTokenRepository $resetTokens,
        private UserAccessTokenRepository $accessTokens,
        private PasswordHasher $passwordHasher,
        private AccessTokenGenerator $tokenGenerator,
        private PasswordResetLinkQueue $linkQueue,
        private PasswordResetMailer $mailer,
        private SiteSettingsService $settings,
        private TransactionManager $transactions,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire(service: 'app.security.user_sign_in_throttle')]
        private SignInThrottle $signInThrottle,
        #[Autowire(param: 'app.user_password_reset_token_ttl')]
        string $tokenTtl,
        #[Autowire(param: 'kernel.default_locale')]
        string $mainLocale,
    ) {
        $this->tokenTtl = new \DateInterval($tokenTtl);
        $this->mainLocale = Locale::from($mainLocale);
    }

    public function requestLink(string $email, Locale $locale): void
    {
        $user = $this->users->findByEmail($email);

        if (null === $user || $user->isBlocked()) {
            return;
        }

        $this->linkQueue->enqueue($user->id(), $locale);
    }

    /**
     * Runs in the queue worker. Earlier unused links of the user stop working: only the link from the last e-mail is valid.
     */
    public function sendLink(int $userId, Locale $locale): void
    {
        $user = $this->users->findById($userId);

        if (null === $user || $user->isBlocked()) {
            return;
        }

        $settings = $this->settings->current();
        $siteUrl = $settings->siteUrl();

        if (null === $siteUrl) {
            $this->logger->error('Password reset e-mail is not sent: the site URL is not set in the settings.');

            return;
        }

        $now = $this->clock->now();
        $plainToken = $this->tokenGenerator->generate();
        $token = new UserPasswordResetToken($user, $this->tokenGenerator->hash($plainToken), $now->add($this->tokenTtl), $now);

        $this->transactions->transactional(function () use ($user, $token): void {
            $this->resetTokens->removeAllOfUser($user);
            $this->resetTokens->add($token);
        });

        $siteName = $settings->siteName()?->resolve($locale, $this->mainLocale)
            ?? (string) parse_url($siteUrl, \PHP_URL_HOST);
        $link = SiteUrls::url($siteUrl, $locale, SiteUrls::RESET_PASSWORD_PATH).'#token='.$plainToken;

        $this->mailer->sendResetLink($user->email(), $link, $siteName, $locale);
    }

    /**
     * Sets the new password and revokes every reset link and every session of the user.
     * The token is consumed atomically, so of two concurrent requests with one token only one succeeds.
     *
     * @throws InvalidPasswordResetToken when the token is unknown, expired, used or replaced, or the user is blocked
     */
    public function resetPassword(#[\SensitiveParameter] string $plainToken, #[\SensitiveParameter] string $newPassword): void
    {
        $tokenHash = $this->tokenGenerator->hash($plainToken);
        $newHash = $this->passwordHasher->hash($newPassword);

        $user = $this->transactions->transactional(function () use ($tokenHash, $newHash) {
            $userId = $this->resetTokens->consume($tokenHash, $this->clock->now());
            $user = null === $userId ? null : $this->users->findById($userId);

            if (null === $user || $user->isBlocked()) {
                return null;
            }

            $user->changePasswordHash($newHash, $this->clock->now());
            $this->resetTokens->removeAllOfUser($user);
            $this->accessTokens->removeAllOfUser($user);

            return $user;
        });

        if (null === $user) {
            throw new InvalidPasswordResetToken();
        }

        // The owner proved access to the e-mail: earlier failed sign-ins no longer delay them (T-092).
        $this->signInThrottle->reset($user->email());
    }

    /**
     * @return int number of removed tokens
     */
    public function removeExpiredTokens(): int
    {
        return $this->resetTokens->removeExpired($this->clock->now());
    }
}
