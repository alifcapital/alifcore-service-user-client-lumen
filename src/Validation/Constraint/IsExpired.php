<?php
declare(strict_types=1);

namespace AlifCapital\UserServiceClient\Validation\Constraint;

use DateInterval;
use DateTimeInterface;
use Lcobucci\Clock\Clock;
use Lcobucci\Clock\SystemClock;
use Lcobucci\JWT\Token;
use Lcobucci\JWT\Token\RegisteredClaims;
use Lcobucci\JWT\Validation\Constraint;
use Lcobucci\JWT\Validation\ConstraintViolation;

/**
 * Requires the "exp" claim and checks that the token is not expired.
 * nbf / iat are checked separately with LooseValidAt.
 */
final class IsExpired implements Constraint
{
    private Clock $clock;
    private DateInterval $leeway;

    public function __construct(?Clock $clock = null, ?DateInterval $leeway = null)
    {
        $this->clock = $clock ?? SystemClock::fromSystemTimezone();
        $this->leeway = $leeway ?? new DateInterval('PT0S');
    }

    public function assert(Token $token): void
    {
        $exp = $token->claims()->get(RegisteredClaims::EXPIRATION_TIME);

        if (! $exp instanceof DateTimeInterface) {
            throw new ConstraintViolation('The token has no expiration time');
        }

        $now = $this->clock->now()->sub($this->leeway);

        if ($exp <= $now) {
            throw new ConstraintViolation('The token is expired');
        }
    }

}
