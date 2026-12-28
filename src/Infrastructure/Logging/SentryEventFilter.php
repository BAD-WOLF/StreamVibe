<?php

declare(strict_types = 1);

namespace App\Infrastructure\Logging;

use App\Infrastructure\Http\ErrorStatus;
use App\Infrastructure\Security\SecretPatterns;
use Sentry\Event;
use Sentry\EventHint;

/**
 * O que a API manda para o Sentry (before_send, config/packages/sentry.yaml): só
 * os erros do servidor, e sem o que identifica alguém ou abre a conta dele.
 *
 * - um pedido errado (400, 401, 404...) é de quem pediu, e fica só no log;
 * - no endereço, nos headers e nas mensagens, o que tem cara de segredo vira
 *   "***" (SecretPatterns), e um email também;
 * - os valores que cada função recebeu saem: podem ser a senha de alguém. O
 *   corpo do pedido nem chega aqui (max_request_body_size).
 *
 * NOTA (dez/2026): criado na revisão de segurança. A senha digitada num cadastro,
 * num login ou numa troca de senha recusados ia para o Sentry. O front já
 * escondia o que manda (hideSecrets.ts).
 */
final readonly class SentryEventFilter
{
    private const string EMAIL_PATTERN = '/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/';

    /**
     * @param \Sentry\Event          $event
     * @param \Sentry\EventHint|null $hint
     *
     * @return \Sentry\Event|null null = não manda
     */
    public function __invoke(Event $event, ?EventHint $hint = null): ?Event
    {
        if ($hint?->exception !== null && ErrorStatus::of($hint->exception) < 500) {
            return null;
        }

        $event->setRequest(self::hideInAll($event->getRequest()));

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::hide($exception->getValue()));

            foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
                $frame->setVars([]);
            }
        }

        return $event;
    }

    /**
     * @template TKey of array-key
     *
     * @param array<TKey, mixed> $values
     *
     * @return array<TKey, mixed>
     */
    private static function hideInAll(array $values): array
    {
        return array_map(static fn(mixed $value): mixed => match (true) {
            is_string($value) => self::hide($value),
            is_array($value) => self::hideInAll($value),
            default => $value,
        }, $values);
    }

    /**
     * @param string $text
     *
     * @return string
     */
    private static function hide(string $text): string
    {
        return (string) preg_replace(self::EMAIL_PATTERN, SecretPatterns::MASK, SecretPatterns::hide($text));
    }
}
