<?php

declare(strict_types = 1);

namespace App\Application\System\DTO\Dependencies\Response\Model;

use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * O servidor de email (`data.mailer` de GET /system/dependencies):
 *
 *     {"transport": "smtp://mailer:1025", "reachable": true,
 *      "latency_ms": 3.1, "error": null}
 *
 * - transport: para onde os emails vão, sem o usuário nem a senha; null
 *   quando o MAILER_DSN não é um endereço válido;
 * - reachable: o servidor aceitou a conexão e, se o MAILER_DSN tem usuário
 *   e senha, o login. null quando não dá para saber sem enviar um email (o
 *   null:// dos testes, um serviço por HTTP);
 * - error: o que deu errado; null quando está tudo certo.
 *
 * NOTA (dez/2026): criado na revisão da fase 3. Com o email fora do ar
 * ninguém confirma o cadastro nem redefine a senha, e o painel não avisava.
 */
final class MailServerStatus
{
    /**
     * @param string|null $transport
     * @param bool|null   $reachable
     * @param float|null  $latencyMs
     * @param string|null $error
     */
    public function __construct(
        public private(set) ?string $transport {
            /**
             * @return string|null
             */ get => $this->transport;
        },
        public private(set) ?bool $reachable {
            /**
             * @return bool|null
             */ get => $this->reachable;
        },
        #[SerializedName('latency_ms')]
        public private(set) ?float $latencyMs {
            /**
             * @return float|null
             */ get => $this->latencyMs;
        },
        public private(set) ?string $error {
            /**
             * @return string|null
             */ get => $this->error;
        },
    ) {
    }

    /**
     * O mesmo estado com outra mensagem de erro (a original sem os segredos).
     *
     * @param string|null $error
     *
     * @return self
     */
    public function withError(?string $error): self
    {
        return new self(
            transport: $this->transport,
            reachable: $this->reachable,
            latencyMs: $this->latencyMs,
            error: $error,
        );
    }
}
