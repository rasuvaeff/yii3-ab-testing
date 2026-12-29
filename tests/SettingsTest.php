<?php

declare(strict_types=1);

namespace Rasuvaeff\Yii3AbTesting\Tests;

use Closure;
use InvalidArgumentException;
use Rasuvaeff\AbTesting\AssignmentContext;
use Rasuvaeff\Yii3AbTesting\Settings;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(Settings::class)]
final class SettingsTest
{
    private const string KEY = '0123456789abcdef0123456789abcdef';

    /**
     * The defaults of `config/params.php` and the ones used without that file are the same.
     */
    #[DataProvider('defaultsProvider')]
    public function hasDefaults(array $params): void
    {
        $settings = new Settings($params);

        Assert::same($settings->experiments(), []);
        Assert::same($settings->dimensions()->filter(new AssignmentContext(attributes: ['country' => 'DE'])), []);
        Assert::same($settings->receiptMaxAge(), 2_592_000);
        Assert::true($settings->keepVariants());
        Assert::false($settings->transferOnSignIn());
        Assert::same($settings->cookies()->set('ab_id', 'x'), 'ab_id=x; Max-Age=31536000; Path=/; Secure; HttpOnly; SameSite=Lax');
        Assert::same($settings->subjectCookieName(), 'ab_id');
        Assert::same($settings->variantsCookieName(), 'ab_variants');
    }

    public static function defaultsProvider(): iterable
    {
        yield 'no params' => [[]];
        yield 'params of the package' => [(require __DIR__ . '/../config/params.php')['rasuvaeff/yii3-ab-testing']];
    }

    public function takesTheParams(): void
    {
        $settings = new Settings([
            'experiments' => ['checkout' => ['anything']],
            'dimensions' => ['country'],
            'signingKeys' => [str_repeat('n', 32), self::KEY],
            'receiptMaxAge' => 60,
            'keepVariants' => false,
            'transferOnSignIn' => true,
            'cookies' => [
                'secure' => false,
                'sameSite' => 'Strict',
                'maxAge' => 600,
                'domain' => 'example.com',
                'path' => '/shop',
                'subject' => 'visitor',
                'variants' => 'tests',
            ],
        ]);

        Assert::same($settings->experiments(), ['checkout' => ['anything']]);
        Assert::same(
            $settings->dimensions()->filter(new AssignmentContext(attributes: ['country' => 'DE', 'city' => 'Bonn'])),
            ['country' => 'DE'],
        );
        Assert::same(
            $settings->signer()->verify('test', (new Settings(['signingKeys' => [self::KEY]]))->signer()->sign('test', 'document')),
            'document',
        );
        Assert::same($settings->receiptMaxAge(), 60);
        Assert::false($settings->keepVariants());
        Assert::true($settings->transferOnSignIn());
        Assert::same(
            $settings->cookies()->set('visitor', 'x'),
            'visitor=x; Max-Age=600; Path=/shop; Domain=example.com; HttpOnly; SameSite=Strict',
        );
        Assert::same($settings->subjectCookieName(), 'visitor');
        Assert::same($settings->variantsCookieName(), 'tests');
    }

    /**
     * @param Closure(Settings): mixed $read
     */
    #[DataProvider('invalidProvider')]
    public function namesTheParamThatIsWrong(mixed $params, Closure $read, string $message): void
    {
        Expect::exception(InvalidArgumentException::class)->withMessage($message);

        $read(new Settings($params));
    }

    public static function invalidProvider(): iterable
    {
        $root = 'rasuvaeff/yii3-ab-testing';
        $nothing = static fn(Settings $settings): null => null;

        yield 'not an array' => ['on', $nothing, "Param \"{$root}\" must be an array, got string"];
        yield 'misspelt key' => [
            ['signingKey' => self::KEY],
            $nothing,
            "Unknown param \"{$root}.signingKey\", expected one of: experiments, dimensions, signingKeys, receiptMaxAge, keepVariants, transferOnSignIn, cookies",
        ];
        yield 'misspelt cookie key' => [
            ['cookies' => ['secured' => false]],
            $nothing,
            "Unknown param \"{$root}.cookies.secured\", expected one of: secure, sameSite, maxAge, domain, path, subject, variants",
        ];
        yield 'cookies' => [['cookies' => false], $nothing, "Param \"{$root}.cookies\" must be an array, got bool"];
        yield 'experiments' => [
            ['experiments' => 'checkout'],
            static fn(Settings $settings): array => $settings->experiments(),
            "Param \"{$root}.experiments\" must be an array, got string",
        ];
        yield 'dimensions' => [
            ['dimensions' => 'country'],
            static fn(Settings $settings): mixed => $settings->dimensions(),
            "Param \"{$root}.dimensions\" must be a list of strings, got string",
        ];
        yield 'one dimension' => [
            ['dimensions' => ['country', 1]],
            static fn(Settings $settings): mixed => $settings->dimensions(),
            "Param \"{$root}.dimensions\" must be a list of strings, got int",
        ];
        yield 'name of a dimension' => [
            ['dimensions' => ['user country']],
            static fn(Settings $settings): mixed => $settings->dimensions(),
            "Invalid param \"{$root}.dimensions\": Invalid dimension name \"user country\": a letter or \"_\", then letters, digits or \"_\", 64 at most",
        ];
        yield 'no key' => [
            [],
            static fn(Settings $settings): mixed => $settings->signer(),
            "Invalid param \"{$root}.signingKeys\": A signing key is required",
        ];
        yield 'one key instead of a list' => [
            ['signingKeys' => self::KEY],
            static fn(Settings $settings): mixed => $settings->signer(),
            "Param \"{$root}.signingKeys\" must be a list of strings, got string",
        ];
        yield 'short key' => [
            ['signingKeys' => ['secret']],
            static fn(Settings $settings): mixed => $settings->signer(),
            "Invalid param \"{$root}.signingKeys\": A signing key must be at least 32 bytes, got 6",
        ];
        yield 'receiptMaxAge' => [
            ['receiptMaxAge' => '60'],
            static fn(Settings $settings): int => $settings->receiptMaxAge(),
            "Param \"{$root}.receiptMaxAge\" must be an integer, got string",
        ];
        yield 'keepVariants' => [
            ['keepVariants' => 'false'],
            static fn(Settings $settings): bool => $settings->keepVariants(),
            "Param \"{$root}.keepVariants\" must be a boolean, got string",
        ];
        yield 'transferOnSignIn' => [
            ['transferOnSignIn' => 1],
            static fn(Settings $settings): bool => $settings->transferOnSignIn(),
            "Param \"{$root}.transferOnSignIn\" must be a boolean, got int",
        ];
        yield 'sameSite' => [
            ['cookies' => ['sameSite' => 'lax']],
            static fn(Settings $settings): mixed => $settings->cookies(),
            "Invalid param \"{$root}.cookies\": sameSite must be Lax, Strict or None, got \"lax\"",
        ];
        yield 'sameSite and secure' => [
            ['cookies' => ['sameSite' => 'None', 'secure' => false]],
            static fn(Settings $settings): mixed => $settings->cookies(),
            "Invalid param \"{$root}.cookies\": SameSite=None requires a Secure cookie",
        ];
        yield 'domain' => [
            ['cookies' => ['domain' => ['example.com']]],
            static fn(Settings $settings): mixed => $settings->cookies(),
            "Invalid param \"{$root}.cookies\": Param \"{$root}.cookies.domain\" must be a string, got array",
        ];
        yield 'cookie name' => [
            ['cookies' => ['subject' => null, 'variants' => 1]],
            static fn(Settings $settings): string => $settings->variantsCookieName(),
            "Param \"{$root}.cookies.variants\" must be a string, got int",
        ];
    }
}
