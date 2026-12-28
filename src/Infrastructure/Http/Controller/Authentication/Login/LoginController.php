<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Authentication\Login;

use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/**
 * POST /api/login_check. Quem faz o login é o firewall (json_login,
 * config/packages/security.yaml), antes de um controller: aqui só chega o
 * pedido que ele não reconhece, sem o Content-Type: application/json.
 *
 * NOTA (dez/2026): criado na revisão de segurança. Sem controller, a resposta
 * era um 404 dizendo que a rota estava mal configurada.
 */
#[AsController]
final class LoginController
{
    /**
     * @return never
     *
     * @throws \Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException
     */
    public function __invoke(): never
    {
        throw new UnsupportedMediaTypeHttpException('Send the email and the password as JSON, with the header Content-Type: application/json');
    }
}
