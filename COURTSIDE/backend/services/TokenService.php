<?php
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

final class TokenService
{
    private const ISSUER = 'courtside';
    private const TTL = 3600;

    // Fail closed when the local signing key is absent or too short.
    private static function secret(): string
    {
        $config = require __DIR__ . '/../config/config.php';
        $key = $config['jwt_secret'] ?? null;
        if (!is_string($key) || strlen(trim($key)) < 32) {
            throw new ServiceException('Sign-in is not configured yet.', 503);
        }
        return $key;
    }

    // Sign a one-hour token with an account ID. The current role is loaded from the database on each request.
    public static function issue(int $id): string
    {
        $now = time();
        return JWT::encode([
            // Issuer identifies this application. Subject identifies the account and carries no password.
            'iss' => self::ISSUER, 'sub' => (string) $id,
            // Issued-at and expiration are Unix seconds. The client cannot extend the signed lifetime.
            'iat' => $now, 'exp' => $now + self::TTL,
        ], self::secret(), 'HS256');
    }

    // Verify the signature with the configured algorithm and validate issuer, lifetime and subject.
    public static function verify(string $token): int
    {
        // The server fixes the verification algorithm instead of trusting a client preference.
        $key = new Key(self::secret(), 'HS256');
        try {
            // The JWT library verifies the signature and time claims before application-specific checks.
            $claims = JWT::decode($token, $key);
            if (($claims->iss ?? null) !== self::ISSUER || !is_int($claims->exp ?? null)
                || !is_int($claims->iat ?? null) || $claims->exp <= time()
                || $claims->exp - $claims->iat > self::TTL
                || !is_string($claims->sub ?? null) || !preg_match('/^[1-9][0-9]*$/D', $claims->sub)) {
                throw new UnexpectedValueException();
            }
            return (int) $claims->sub;
        } catch (UnexpectedValueException | DomainException | InvalidArgumentException | TypeError $error) {
            throw new ServiceException('Session invalid or expired. Please log in again.', 401);
        }
    }
}
