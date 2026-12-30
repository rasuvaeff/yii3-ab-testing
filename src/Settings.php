<?php

declare(strict_types=1);

namespace Rasuvaeff\Yii3AbTesting;

use InvalidArgumentException;
use Rasuvaeff\AbTesting\DimensionAllowList;
use Rasuvaeff\AbTesting\Web\CookieSettings;
use Rasuvaeff\AbTesting\Web\SameSite;
use Rasuvaeff\AbTesting\Web\ValueSigner;
use SensitiveParameter;

/**
 * The params of this package. A misspelt key or a wrong type is an error that
 * names the param; a value is checked when something needs it, so a console
 * command works without a signing key. Null means "not set" and gives the
 * default of the param.
 *
 * @internal
 */
final readonly class Settings
{
    private const string ROOT = 'rasuvaeff/yii3-ab-testing';

    private const array KEYS = [
        'experiments', 'dimensions', 'signingKey', 'previousSigningKeys', 'receiptMaxAge', 'keepVariants',
        'transferOnSignIn', 'cookies',
    ];

    private const array COOKIE_KEYS = ['secure', 'sameSite', 'maxAge', 'domain', 'path', 'subject', 'variants'];

    /** @var array<array-key, mixed> */
    private array $params;

    /** @var array<array-key, mixed> */
    private array $cookies;

    public function __construct(#[SensitiveParameter] mixed $params)
    {
        $this->params = self::map('', $params, self::KEYS);
        $this->cookies = self::map('cookies', $this->params['cookies'] ?? [], self::COOKIE_KEYS);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function experiments(): array
    {
        return self::map('experiments', $this->params['experiments'] ?? []);
    }

    public function dimensions(): DimensionAllowList
    {
        $names = self::strings('dimensions', $this->params['dimensions'] ?? []);

        return self::named('dimensions', static fn(): DimensionAllowList => new DimensionAllowList(...$names));
    }

    /**
     * The key that signs is one string and not the head of a list on purpose:
     * `yiisoft/config` appends the lists of two layers to each other, and with a
     * list the key of the lower layer, the one in the repository, would go on
     * signing in production. A string of a later layer replaces the earlier one.
     */
    public function signer(): ValueSigner
    {
        $current = isset($this->params['signingKey']) ? [self::string('signingKey', $this->params['signingKey'])] : [];
        $previous = self::strings('previousSigningKeys', $this->params['previousSigningKeys'] ?? []);
        $signer = self::named('signingKey', static fn(): ValueSigner => new ValueSigner($current));

        return $previous === [] ? $signer : self::named(
            'previousSigningKeys',
            static fn(): ValueSigner => new ValueSigner(array_merge($current, $previous)),
        );
    }

    public function receiptMaxAge(): int
    {
        return self::integer('receiptMaxAge', $this->params['receiptMaxAge'] ?? 2_592_000);
    }

    public function keepVariants(): bool
    {
        return self::boolean('keepVariants', $this->params['keepVariants'] ?? true);
    }

    public function transferOnSignIn(): bool
    {
        return self::boolean('transferOnSignIn', $this->params['transferOnSignIn'] ?? false);
    }

    public function cookies(): CookieSettings
    {
        $sameSite = self::string('cookies.sameSite', $this->cookies['sameSite'] ?? SameSite::Lax->value);

        return self::named('cookies', fn(): CookieSettings => new CookieSettings(
            secure: self::boolean('cookies.secure', $this->cookies['secure'] ?? true),
            sameSite: SameSite::tryFrom($sameSite)
                ?? throw new InvalidArgumentException(sprintf('sameSite must be Lax, Strict or None, got "%s"', $sameSite)),
            maxAge: self::integer('cookies.maxAge', $this->cookies['maxAge'] ?? 31_536_000),
            domain: isset($this->cookies['domain']) ? self::string('cookies.domain', $this->cookies['domain']) : null,
            path: self::string('cookies.path', $this->cookies['path'] ?? '/'),
        ));
    }

    public function subjectCookieName(): string
    {
        return self::string('cookies.subject', $this->cookies['subject'] ?? 'ab_id');
    }

    public function variantsCookieName(): string
    {
        return self::string('cookies.variants', $this->cookies['variants'] ?? 'ab_variants');
    }

    /**
     * @param ?list<string> $known null allows any key
     *
     * @return array<array-key, mixed>
     */
    private static function map(string $param, #[SensitiveParameter] mixed $value, ?array $known = null): array
    {
        if (!\is_array($value)) {
            throw self::invalid($param, 'an array', $value);
        }

        $unknown = $known === null ? [] : array_diff(array_keys($value), $known);

        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(
                'Unknown param "%s", expected one of: %s',
                self::path(ltrim($param . '.' . reset($unknown), '.')),
                implode(', ', $known ?? []),
            ));
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private static function strings(string $param, #[SensitiveParameter] mixed $values): array
    {
        if (!\is_array($values)) {
            throw self::invalid($param, 'a list of strings', $values);
        }

        $strings = [];

        /** @var mixed $value */
        foreach ($values as $value) {
            $strings[] = \is_string($value) ? $value : throw self::invalid($param, 'a list of strings', $value);
        }

        return $strings;
    }

    private static function string(string $param, mixed $value): string
    {
        return \is_string($value) ? $value : throw self::invalid($param, 'a string', $value);
    }

    private static function integer(string $param, mixed $value): int
    {
        return \is_int($value) ? $value : throw self::invalid($param, 'an integer', $value);
    }

    /**
     * Not a truthiness check: 'false' from an environment variable is truthy.
     */
    private static function boolean(string $param, mixed $value): bool
    {
        return \is_bool($value) ? $value : throw self::invalid($param, 'a boolean', $value);
    }

    /**
     * @template T
     *
     * @param callable(): T $create
     *
     * @return T
     */
    private static function named(string $param, callable $create): mixed
    {
        try {
            return $create();
        } catch (InvalidArgumentException $failure) {
            throw new InvalidArgumentException(
                message: sprintf('Invalid param "%s": %s', self::path($param), $failure->getMessage()),
                previous: $failure,
            );
        }
    }

    private static function invalid(string $param, string $expected, mixed $actual): InvalidArgumentException
    {
        return new InvalidArgumentException(
            sprintf('Param "%s" must be %s, got %s', self::path($param), $expected, get_debug_type($actual)),
        );
    }

    private static function path(string $param): string
    {
        return $param === '' ? self::ROOT : self::ROOT . '.' . $param;
    }
}
