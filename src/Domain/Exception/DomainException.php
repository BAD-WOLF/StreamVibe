<?php

declare(strict_types = 1);

namespace App\Domain\Exception;

use Exception;
use Throwable;

/**
 *
 */
abstract class DomainException extends Exception
{
    /** @var array<string, mixed> */
    public array $context = [] {
        get {
            return $this->context;
        }
    }

    /** O texto da mensagem antes dos valores; null = a própria mensagem. */
    private ?string $template = null;

    /** @var array<string, string> os valores do texto: ['{id}' => '7'] */
    private array $parameters = [];

    /**
     * @param string               $message
     * @param int                  $code
     * @param \Throwable|null      $previous
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        array $context = []
    ) {
        parent::__construct($message, $code, $previous);
        $this->context = $context;
    }

    /**
     * Getter explícito para $context.
     *
     * Necessário porque o ExceptionListener chama $exception->getContext()
     * genericamente em praticamente todos os handlers. A propriedade
     * $context já é pública (com property hook), mas sem este método
     * qualquer subclasse quebra com "Call to undefined method getContext()".
     *
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    /**
     * Acrescenta dados ao contexto da exceção e devolve a própria
     * instância (para encadear no `throw`).
     *
     * NOTA (bug corrigido, out/2026): antes fazia `$new = clone $this`.
     * O PHP não deixa clonar Exception (o __clone é privado e final), então
     * toda chamada lançava Error "Trying to clone an uncloneable object" —
     * a exceção de domínio virava 500 genérico. O GetImageUseCase chamava
     * este método 5 vezes (formato inválido, MIME, rate limit...), e
     * qualquer um desses caminhos de erro respondia 500 em vez de 400/422.
     * Exceção não precisa ser imutável: é criada, enriquecida e lançada
     * na mesma linha, então alterar a própria instância é seguro.
     *
     * @param array<string, mixed> $context
     *
     * @return $this
     */
    public function withContext(array $context): static
    {
        $this->context = array_merge($this->context, $context);

        return $this;
    }

    /**
     * Uma mensagem com valores: o texto e eles ficam separados, para quem
     * responde (o ExceptionListener) traduzir o texto e só então pôr os valores.
     *
     * NOTA (dez/2026): criado com as mensagens da API em português e espanhol.
     * O domínio segue sem saber de idioma: aqui o texto é sempre em inglês.
     *
     * @param string                          $template   ex.: 'User with ID {id} not found'
     * @param array<string, string|int|float> $parameters ex.: ['{id}' => 7]
     *
     * @return $this
     */
    public function withMessage(string $template, array $parameters): static
    {
        $this->template = $template;
        $this->parameters = array_map(strval(...), $parameters);
        $this->message = strtr($template, $this->parameters);

        return $this;
    }

    /**
     * @return string
     */
    public function getTemplate(): string
    {
        return $this->template ?? $this->message;
    }

    /**
     * @return array<string, string>
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * @return string
     */
    abstract public function getErrorType(): string;
}
