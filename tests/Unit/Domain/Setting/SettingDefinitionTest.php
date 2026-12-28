<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Setting;

use App\Domain\Setting\ValueObject\SettingDefinition;
use App\Domain\Setting\ValueObject\SettingGroup;
use App\Domain\Setting\ValueObject\SettingType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * SettingDefinition: o valor que o owner grava é normalizado (espaços,
 * booleanos, listas, a barra do fim) e conferido pelo formato do tipo.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingDefinitionTest extends TestCase
{
    /**
     * @return iterable<string, array{SettingType, string, string}>
     */
    public static function normalizationProvider(): iterable
    {
        yield 'spaces around' => [SettingType::Text, '  a token  ', 'a token'];
        yield 'true as on' => [SettingType::Boolean, 'ON', 'true'];
        yield 'true as 1' => [SettingType::Boolean, '1', 'true'];
        yield 'false as no' => [SettingType::Boolean, ' no ', 'false'];
        yield 'an unknown boolean stays' => [SettingType::Boolean, 'maybe', 'maybe'];
        yield 'hosts without spaces nor empty items' => [SettingType::HostList, ' a.example.com, ,.b.example.com ,', 'a.example.com,.b.example.com'];
        yield 'origins without spaces' => [SettingType::OriginList, 'https://a.example , https://b.example', 'https://a.example,https://b.example'];
        yield 'url without the final slash' => [SettingType::Url, 'https://example.com/', 'https://example.com'];
        yield 'a dsn stays' => [SettingType::Dsn, ' smtp://user:pass@host:25 ', 'smtp://user:pass@host:25'];
    }

    #[DataProvider('normalizationProvider')]
    public function testNormalize(SettingType $type, string $value, string $expected): void
    {
        self::assertSame($expected, self::definition($type)->normalize($value));
    }

    /**
     * @return iterable<string, array{SettingType, string}>
     */
    public static function validValueProvider(): iterable
    {
        yield 'text' => [SettingType::Text, 'eyJhbGciOiJIUzI1NiJ9.e30.abc'];
        yield 'boolean' => [SettingType::Boolean, 'false'];
        yield 'choice' => [SettingType::Choice, 'debug'];
        yield 'url' => [SettingType::Url, 'https://api.example.com'];
        yield 'url with port and path' => [SettingType::Url, 'http://localhost:8000/base'];
        yield 'url with {hostname}' => [SettingType::Url, 'http://{hostname}:8000'];
        yield 'regex' => [SettingType::Regex, '^https?://(localhost|127\.0\.0\.1)(:[0-9]+)?$'];
        yield 'regex with two options' => [SettingType::Regex, '^https://a\.example$|^https://[a-z|]+\.example$'];
        yield 'regex wildcard' => [SettingType::Regex, '*'];
        yield 'host list' => [SettingType::HostList, 'ui-streamvibe.duckdns.org,.example.com,localhost,172.24.176.65'];
        yield 'any host' => [SettingType::HostList, '*'];
        yield 'origin list' => [SettingType::OriginList, 'https://image.tmdb.org,http://localhost:8000,https://*.ingest.sentry.io'];
        yield 'dsn' => [SettingType::Dsn, 'smtp://user:pass@smtp.example.com:587?verify_peer=0'];
        yield 'null dsn' => [SettingType::Dsn, 'null://null'];
        yield 'failover dsn' => [SettingType::Dsn, 'failover(smtp://a:b@x:25 smtp://c:d@y:25)'];
        yield 'dsn of sentry' => [SettingType::SentryDsn, 'https://0a1b2c3d@o123.ingest.us.sentry.io/4567'];
        yield 'dsn of a sentry of your own' => [SettingType::SentryDsn, 'http://key@sentry.example:9000/sub/7'];
    }

    #[DataProvider('validValueProvider')]
    public function testAValidValueHasNoViolation(SettingType $type, string $value): void
    {
        self::assertNull(self::definition($type)->violation($value));
    }

    /**
     * @return iterable<string, array{SettingType, string, string}>
     */
    public static function invalidValueProvider(): iterable
    {
        yield 'empty' => [SettingType::Text, '', 'The value cannot be empty'];
        yield 'two lines' => [SettingType::Text, "a\nb", 'The value must be a single line of text'];
        yield 'too long' => [SettingType::Text, str_repeat('a', SettingDefinition::MAX_LENGTH + 1), 'The value cannot be longer than {max} characters'];
        yield 'boolean' => [SettingType::Boolean, 'maybe', 'Use true or false'];
        yield 'choice' => [SettingType::Choice, 'verbose', 'Use one of: {choices}'];
        yield 'url without scheme' => [SettingType::Url, 'api.example.com', 'Use an address that starts with http:// or https://, without ? or #'];
        yield 'url of another scheme' => [SettingType::Url, 'ftp://example.com', 'Use an address that starts with http:// or https://, without ? or #'];
        yield 'url with credentials' => [SettingType::Url, 'https://user:pass@example.com', 'Use an address that starts with http:// or https://, without ? or #'];
        yield 'url with a query' => [SettingType::Url, 'https://example.com/?next=x', 'Use an address that starts with http:// or https://, without ? or #'];
        yield 'url with a fragment' => [SettingType::Url, 'https://example.com/#x', 'Use an address that starts with http:// or https://, without ? or #'];
        yield 'regex for any address with the text' => [SettingType::Regex, 'localhost', 'Start with ^ and end with $: without them, any address that contains the text is allowed'];
        yield 'regex without the end' => [SettingType::Regex, '^https://example\.com', 'Start with ^ and end with $: without them, any address that contains the text is allowed'];
        yield 'regex with an escaped end' => [SettingType::Regex, '^https://example\.com\$', 'Start with ^ and end with $: without them, any address that contains the text is allowed'];
        yield 'regex with an open option' => [SettingType::Regex, '^https://a\.example$|b\.example$', 'Start with ^ and end with $: without them, any address that contains the text is allowed'];
        yield 'regex that does not compile' => [SettingType::Regex, '^(https?://', 'Use a valid regular expression (without delimiters), or *'];
        yield 'host with a scheme' => [SettingType::HostList, 'https://example.com', 'Use host names separated by commas (.example.com covers the subdomains), or * alone'];
        yield 'any host among others' => [SettingType::HostList, 'example.com,*', 'Use host names separated by commas (.example.com covers the subdomains), or * alone'];
        yield 'origin without scheme' => [SettingType::OriginList, 'image.tmdb.org', 'Use origins like https://example.com, separated by commas'];
        yield 'origin with a path' => [SettingType::OriginList, 'https://example.com/path', 'Use origins like https://example.com, separated by commas'];
        yield 'dsn without scheme' => [SettingType::Dsn, 'mailer:1025', 'Use a DSN like scheme://user:password@host:port'];
        yield 'dsn of the email in the place of the sentry one' => [SettingType::SentryDsn, 'smtp://user:pass@smtp.example.com:587', 'Use the DSN of a Sentry project, like https://key@host/123'];
        yield 'dsn of sentry with the secret' => [SettingType::SentryDsn, 'https://key:secret@o1.ingest.sentry.io/42', 'Use the DSN of a Sentry project, like https://key@host/123'];
        yield 'dsn of sentry without the project' => [SettingType::SentryDsn, 'https://key@o1.ingest.sentry.io', 'Use the DSN of a Sentry project, like https://key@host/123'];
        yield 'dsn of sentry with a query' => [SettingType::SentryDsn, 'https://key@o1.ingest.sentry.io/42?a=1', 'Use the DSN of a Sentry project, like https://key@host/123'];
        yield 'empty failover' => [SettingType::Dsn, 'failover( )', 'Use a DSN like scheme://user:password@host:port'];
    }

    #[DataProvider('invalidValueProvider')]
    public function testAnInvalidValueHasAViolation(SettingType $type, string $value, string $message): void
    {
        self::assertSame($message, self::definition($type)->violation($value)?->message);
    }

    public function testTheParametersOfTheMessages(): void
    {
        self::assertSame(['{max}' => '2000'], self::definition(SettingType::Text)->violation(str_repeat('a', 2001))?->parameters);
        self::assertSame(['{choices}' => 'debug, info'], self::definition(SettingType::Choice)->violation('x')?->parameters);
    }

    public function testEmptyIsValidOnlyWhenTheSettingAllowsIt(): void
    {
        $allowsEmpty = new SettingDefinition('FRONT_API_URL', SettingGroup::Front, SettingType::Url, overridable: true, allowsEmpty: true);

        self::assertNull($allowsEmpty->violation(''));
        self::assertNotNull(self::definition(SettingType::Url)->violation(''));
    }

    public function testItemsOfAList(): void
    {
        self::assertSame(['a', 'b'], self::definition(SettingType::HostList)->items(' a ,, b ,'));
        self::assertSame([], self::definition(SettingType::OriginList)->items(''));
    }

    private static function definition(SettingType $type): SettingDefinition
    {
        return new SettingDefinition('A_SETTING', SettingGroup::Application, $type, overridable: true, choices: ['debug', 'info']);
    }
}
