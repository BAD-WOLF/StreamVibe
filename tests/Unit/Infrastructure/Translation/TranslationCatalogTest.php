<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Translation;

use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\ExpiredResetTokenException;
use App\Domain\Exception\PermissionDeniedException;
use App\Domain\Exception\ResetTokenNotFoundException;
use App\Domain\Exception\UserValidationException;
use FilesystemIterator;
use PhpToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Yaml\Yaml;

/**
 * Os catálogos de translations/ acompanham o código: um texto novo da API sem
 * tradução falha aqui, em vez de aparecer em inglês para quem usa em português.
 *
 * Os textos saem do próprio código: o primeiro argumento de trans(),
 * withMessage() e SettingValueViolation, o que rejected() recebe, e o message:
 * (e parecidos) das regras de validação. Os comandos do console ficam de fora:
 * falam com quem administra o servidor, em inglês.
 *
 * NOTA (dez/2026): criado com as traduções da API.
 */
final class TranslationCatalogTest extends TestCase
{
    private const string PROJECT = __DIR__ . '/../../../..';

    private const array LOCALES = ['pt_BR', 'es'];

    /** Onde o primeiro argumento é um texto do domínio messages. */
    private const array TEXT_FIRST = ['trans', 'withMessage', 'SettingValueViolation', 'rejected'];

    private const array CONSTRAINT_MESSAGES = ['message', 'minMessage', 'maxMessage', 'exactMessage', 'notInRangeMessage'];

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function catalogProvider(): iterable
    {
        foreach (['messages', 'validators', 'security', 'fields'] as $domain) {
            foreach (self::LOCALES as $locale) {
                yield "{$domain}.{$locale}" => [$domain, $locale];
            }
        }
    }

    #[DataProvider('catalogProvider')]
    public function testEveryLanguageHasTheSameTextsAndValues(string $domain, string $locale): void
    {
        $catalog = self::catalog($domain, $locale);

        self::assertSame(array_keys(self::catalog($domain, self::LOCALES[0])), array_keys($catalog));

        foreach ($catalog as $text => $translation) {
            self::assertNotSame('', trim($translation), $text);
            self::assertSame(self::placeholders($text), self::placeholders($translation), $text);
        }
    }

    public function testEveryTextOfTheCodeHasATranslation(): void
    {
        $texts = $rules = [];

        foreach (self::sources() as $path) {
            // fora da Application, um message: é exemplo do Swagger
            $isRule = str_contains($path, '/src/Application/');
            $tokens = array_values(array_filter(
                PhpToken::tokenize((string) file_get_contents($path)),
                static fn (PhpToken $token): bool => !$token->isIgnorable(),
            ));

            foreach ($tokens as $index => $token) {
                $next = $tokens[$index + 1]->text ?? '';

                if ($token->is(T_STRING) && $next === '(' && in_array($token->text, self::TEXT_FIRST, true)) {
                    array_push($texts, ...self::textsOfCall($tokens, $index + 1));
                } elseif ($isRule && $next === ':' && in_array($token->text, self::CONSTRAINT_MESSAGES, true) && $tokens[$index + 2]->is(T_CONSTANT_ENCAPSED_STRING)) {
                    $rules[] = self::unquote($tokens[$index + 2]->text);
                } elseif (str_ends_with($token->text, '_MESSAGE') && $next === '=') {
                    $texts[] = self::unquote($tokens[$index + 2]->text);
                }
            }
        }

        self::assertGreaterThan(100, count(array_unique($texts)));
        self::assertGreaterThan(40, count(array_unique($rules)));
        self::assertSame([], array_values(array_diff(array_unique($texts), array_keys(self::catalog('messages', 'pt_BR')))));
        self::assertSame([], array_values(array_diff(array_unique($rules), array_keys(self::catalog('validators', 'pt_BR')))));
    }

    /**
     * As exceções do domínio com o texto pronto, sem withMessage().
     */
    public function testTheFixedTextsOfTheDomainHaveATranslation(): void
    {
        $texts = [
            BusinessLogicException::lastOwner()->getTemplate(),
            ExpiredResetTokenException::tokenExpired('token')->getTemplate(),
            PermissionDeniedException::ownAccount()->getTemplate(),
            new PermissionDeniedException()->getTemplate(),
            ResetTokenNotFoundException::byToken('token')->getTemplate(),
            UserValidationException::invalidRequestBody()->getTemplate(),
            ...UserValidationException::invalidRequestBody()->getErrors(),
            UserValidationException::multipleValidationErrors([])->getTemplate(),
            ...array_values(UserValidationException::requiredFieldMissing('query')->getContext()['field_errors']),
        ];

        self::assertSame([], array_values(array_diff($texts, array_keys(self::catalog('messages', 'pt_BR')))));
    }

    /**
     * @return array<string, string>
     */
    private static function catalog(string $domain, string $locale): array
    {
        return Yaml::parseFile(self::PROJECT . "/translations/{$domain}.{$locale}.yaml");
    }

    /**
     * @return list<string> {limit}, {{ limit }}, %count%, %s
     */
    private static function placeholders(string $text): array
    {
        preg_match_all('/\{\{ \w+ \}\}|\{\w+\}|%\w+%|%s/', $text, $matches);
        sort($matches[0]);

        return $matches[0];
    }

    /**
     * @return iterable<string>
     */
    private static function sources(): iterable
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::PROJECT . '/src', FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->getExtension() === 'php' && !str_ends_with($file->getFilename(), 'Command.php')) {
                yield $file->getPathname();
            }
        }
    }

    /**
     * Os textos (com espaço: um nome de campo não é texto) entre os
     * argumentos de uma chamada, até o primeiro array: ali já são os valores.
     *
     * @param list<PhpToken> $tokens
     *
     * @return list<string>
     */
    private static function textsOfCall(array $tokens, int $parenthesis): array
    {
        $texts = [];
        $depth = 0;

        for ($index = $parenthesis; isset($tokens[$index]); $index++) {
            $token = $tokens[$index];
            $depth += match ($token->text) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };

            if ($depth === 0 || $token->text === '[') {
                break;
            }

            if ($token->is(T_CONSTANT_ENCAPSED_STRING) && str_contains($token->text, ' ')) {
                $texts[] = self::unquote($token->text);
            }
        }

        return $texts;
    }

    private static function unquote(string $literal): string
    {
        return stripslashes(substr($literal, 1, -1));
    }
}
