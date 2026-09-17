<?php

declare(strict_types=1);

/*
 * This file is part of the kreativsoehne/sulu-recaptcha-bundle package.
 *
 * (c) Kreativ&Söhne GmbH
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KreativSoehne\SuluRecaptchaBundle\Validator\Constraints;

use KreativSoehne\SuluRecaptchaBundle\Config\MissingTokenBehaviour;
use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfiguration;
use KreativSoehne\SuluRecaptchaBundle\Config\RecaptchaConfigurationProviderInterface;
use KreativSoehne\SuluRecaptchaBundle\Verification\RecaptchaVerifierInterface;
use KreativSoehne\SuluRecaptchaBundle\Verification\VerificationResult;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/**
 * The whole decision in one place.
 *
 * It is stateless across submissions on purpose: nothing is remembered between
 * two attempts. Either a v2 answer is enclosed, then it decides, or the score
 * decides, and the borderline case simply asks again with a checkbox.
 */
final class RecaptchaValidator extends ConstraintValidator
{
    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly RecaptchaVerifierInterface $verifier,
        private readonly RecaptchaConfigurationProviderInterface $configurationProvider,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Recaptcha) {
            throw new UnexpectedTypeException($constraint, Recaptcha::class);
        }

        $config = $this->configurationProvider->current();

        if (!$config->isActive()) {
            return;
        }

        $action = $constraint->action;
        $threshold = $config->thresholdFor($action, $constraint->threshold);
        $challengeToken = $this->token($value, 'v2');
        $scoreToken = $this->token($value, 'v3');

        // Only look at a checkbox answer if a checkbox could have been asked
        // for. Otherwise anyone could send an arbitrary v2 field and land in a
        // dead end that no widget can resolve.
        if ('' !== $challengeToken && $config->hasChallenge()) {
            $this->validateChallenge($config, $challengeToken, $action, $constraint);

            return;
        }

        if ('' === $scoreToken) {
            $this->handleMissingToken($config, $action, $constraint);

            return;
        }

        $result = $this->verifier->verify($config->getV3Secret(), $scoreToken);

        if ($result->unavailable) {
            $this->handleUnverifiable($config, $constraint, 'unverifiable', $action, ['threshold' => $threshold, 'reason' => $result->unavailableReason]);

            return;
        }

        if (!$result->success) {
            $this->logFailedToken($result, $action);
            $this->demandChallenge($config, $constraint, $action, ['score' => null, 'threshold' => $threshold]);

            return;
        }

        if (null !== $result->action && $result->action !== $action) {
            $this->log('action_mismatch', $action, ['expected' => $action, 'received' => $result->action], 'warning');
            $this->demandChallenge($config, $constraint, $action, ['score' => $result->score, 'threshold' => $threshold]);

            return;
        }

        $score = $result->score ?? 0.0;

        if ($score >= $threshold) {
            $this->log('passed', $action, ['score' => $score, 'threshold' => $threshold]);

            return;
        }

        $this->demandChallenge($config, $constraint, $action, ['score' => $score, 'threshold' => $threshold]);
    }

    /**
     * A v2 answer outranks everything: the visitor did the work by hand, so the
     * score of that submission no longer matters.
     */
    private function validateChallenge(RecaptchaConfiguration $config, string $token, string $action, Recaptcha $constraint): void
    {
        $result = $this->verifier->verify($config->getV2Secret(), $token);

        if ($result->unavailable) {
            $this->handleUnverifiable($config, $constraint, 'challenge_unverifiable', $action, ['reason' => $result->unavailableReason]);

            return;
        }

        if ($result->success) {
            $this->log('challenge_passed', $action, []);

            return;
        }

        $this->log('challenge_failed', $action, ['errors' => $result->errorCodes], 'notice');

        $this->context->buildViolation($constraint->challengeFailedMessage)
            ->setCode(Recaptcha::CHALLENGE_FAILED_ERROR)
            ->addViolation();
    }

    /**
     * No token at all: script blocked, offline, or consent declined. Graceful
     * degradation is the standard here, the rate limiting of the project carries
     * this case. A project that wants the opposite says so with "reject".
     */
    private function handleMissingToken(RecaptchaConfiguration $config, string $action, Recaptcha $constraint): void
    {
        if (MissingTokenBehaviour::Reject === $config->getOnMissingToken()) {
            $this->log('missing_token_rejected', $action, [], 'notice');

            $this->context->buildViolation($constraint->consentRequiredMessage)
                ->setCode(Recaptcha::CONSENT_REQUIRED_ERROR)
                ->addViolation();

            return;
        }

        if (MissingTokenBehaviour::Challenge === $config->getOnMissingToken() && $config->hasChallenge()) {
            $this->log('missing_token_challenge', $action, []);

            $this->context->buildViolation($constraint->challengeMessage)
                ->setCode(Recaptcha::CHALLENGE_REQUIRED_ERROR)
                ->addViolation();

            return;
        }

        $this->log('missing_token_passed', $action, []);
    }

    /**
     * Google could not be asked. The standard lets that through, because an
     * outage at Google must not take a contact form down with it.
     *
     * With "reject" it goes the other way: a project that submits nothing
     * unchecked cannot have a mode in which an outage opens the door. The price
     * is the one it chose, and the log line names the reason.
     *
     * @param array<string, mixed> $context
     */
    private function handleUnverifiable(RecaptchaConfiguration $config, Recaptcha $constraint, string $outcome, string $action, array $context): void
    {
        if (MissingTokenBehaviour::Reject !== $config->getOnMissingToken()) {
            $this->log('passed_' . $outcome, $action, $context);

            return;
        }

        $this->log('rejected_' . $outcome, $action, $context, 'warning');

        $this->context->buildViolation($constraint->unverifiableMessage)
            ->setCode(Recaptcha::UNVERIFIABLE_ERROR)
            ->addViolation();
    }

    /**
     * The borderline case. Without a configured v2 key pair there is nothing to
     * escalate to, and a hard rejection is exactly what this bundle avoids.
     *
     * @param array<string, mixed> $context
     */
    private function demandChallenge(RecaptchaConfiguration $config, Recaptcha $constraint, string $action, array $context): void
    {
        if (!$config->hasChallenge()) {
            if (MissingTokenBehaviour::Reject === $config->getOnMissingToken()) {
                $this->log('rejected_without_challenge_configured', $action, $context, 'warning');

                $this->context->buildViolation($constraint->challengeFailedMessage)
                    ->setCode(Recaptcha::CHALLENGE_FAILED_ERROR)
                    ->addViolation();

                return;
            }

            $this->log('passed_without_challenge_configured', $action, $context, 'warning');

            return;
        }

        $this->log('challenge_required', $action, $context);

        $this->context->buildViolation($constraint->challengeMessage)
            ->setCode(Recaptcha::CHALLENGE_REQUIRED_ERROR)
            ->addViolation();
    }

    private function logFailedToken(VerificationResult $result, string $action): void
    {
        if ($result->isConfigurationFailure()) {
            $this->log('secret_rejected', $action, ['errors' => $result->errorCodes], 'error');

            return;
        }

        $this->log(
            $result->isTokenExpiredOrUsed() ? 'token_expired' : 'token_invalid',
            $action,
            ['errors' => $result->errorCodes],
        );
    }

    /**
     * Operational log without any personal reference: no IP, no identifier, only
     * what is needed to set the threshold of a form on evidence.
     *
     * @param array<string, mixed> $context
     */
    private function log(string $outcome, string $action, array $context, string $level = 'info'): void
    {
        $this->logger->log(
            $level,
            'reCAPTCHA check finished.',
            ['outcome' => $outcome, 'action' => $action] + $context,
        );
    }

    /**
     * Reads one of the two tokens out of the submitted value. A plain string is
     * treated as the v3 token, which keeps the constraint usable outside the
     * form type of this bundle.
     */
    private function token(mixed $value, string $key): string
    {
        if (\is_string($value)) {
            return 'v3' === $key ? \trim($value) : '';
        }

        if (!\is_array($value)) {
            return '';
        }

        $token = $value[$key] ?? null;

        return \is_string($token) ? \trim($token) : '';
    }
}
