<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Authentication\Shared\Validation;

use App\Application\Authentication\Shared\Validation\NewPassword;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Constraints\NotCompromisedPasswordValidator;
use Symfony\Component\Validator\Validation;

/**
 * NewPassword e o serviço de senhas vazadas (haveibeenpwned): uma senha
 * vazada é recusada, e com o serviço fora do ar as outras regras continuam
 * valendo.
 *
 * NOTA (dez/2026): criado quando o cadastro deixou de responder 500 com o
 * serviço fora do ar.
 */
final class NewPasswordTest extends TestCase
{
    private const string PASSWORD = 'Uma-Senha-Bem-Longa-2026!';

    public function testALeakedPasswordIsRefused(): void
    {
        $leaked = substr(strtoupper(sha1(self::PASSWORD)), 5) . ':42';

        self::assertCount(1, $this->violations(self::PASSWORD, new MockResponse($leaked)));
    }

    public function testAPasswordThatDidNotLeakIsAccepted(): void
    {
        self::assertSame([], $this->violations(self::PASSWORD, new MockResponse(str_repeat('0', 35) . ':1')));
    }

    public function testWithTheServiceDownAGoodPasswordIsAccepted(): void
    {
        self::assertSame([], $this->violations(self::PASSWORD, new MockResponse('', ['error' => 'Could not resolve host'])));
        self::assertSame([], $this->violations(self::PASSWORD, new MockResponse('', ['http_code' => 503])));
    }

    public function testWithTheServiceDownTheOtherRulesStillApply(): void
    {
        self::assertNotSame([], $this->violations('curta', new MockResponse('', ['error' => 'Could not resolve host'])));
        self::assertNotSame([], $this->violations('aaaaaaaaaaaaaaaa', new MockResponse('', ['error' => 'Could not resolve host'])));
    }

    /**
     * @return list<string>
     */
    private function violations(string $password, MockResponse $leakedPasswords): array
    {
        $validator = Validation::createValidatorBuilder()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                NotCompromisedPasswordValidator::class => new NotCompromisedPasswordValidator(
                    new MockHttpClient($leakedPasswords),
                ),
            ]))
            ->getValidator();

        $messages = [];
        foreach ($validator->validate($password, new NewPassword()) as $violation) {
            $messages[] = (string) $violation->getMessage();
        }

        return $messages;
    }
}
