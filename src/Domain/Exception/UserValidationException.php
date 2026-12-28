<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use Throwable;

final class UserValidationException extends ValidationException
{
    /**
     * @param string               $message
     * @param list<string>         $errors
     * @param int                  $code
     * @param \Throwable|null      $previous
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message = "User validation failed",
        array $errors = [],
        int $code = 400,
        ?Throwable $previous = null,
        array $context = []
    ) {
        parent::__construct($message, $errors, $code, $previous, $context);
    }

    #[\Override]
    public function getErrorType(): string
    {
        return "user_validation_error";
    }

    /**
     * NOTA (bug corrigido, out/2026): as chaves de $fieldErrors deveriam ser
     * nomes de campo ("movie_id"), mas o GetImageUseCase passava uma lista
     * (chaves 0, 1, 2...). Com strict_types, ucfirst(0) é TypeError, e o
     * erro de validação virava 500. Agora chave numérica vira mensagem sem
     * prefixo de campo, e chave de texto continua "Campo: mensagem".
     *
     * @param array<int|string, string> $fieldErrors
     *
     * @return self
     */
    public static function multipleValidationErrors(array $fieldErrors): self
    {
        $errors = [];
        $context = ["field_errors" => []];

        foreach ($fieldErrors as $field => $fieldError) {
            $errors[] = is_int($field)
                ? $fieldError
                : sprintf("%s: %s", ucfirst($field), $fieldError);
            $context["field_errors"][$field] = $fieldError;
        }

        return new self(
            "Multiple validation errors occurred",
            $errors,
            400,
            null,
            $context
        )->withFieldErrors($fieldErrors);
    }

    public static function requiredFieldMissing(string $fieldName): self
    {
        return self::multipleValidationErrors([$fieldName => 'This field is required'])
            ->withMessage("Required field '{field}' is missing", ['{field}' => $fieldName]);
    }

    /**
     * O corpo da requisição não é um objeto JSON (vazio, malformado ou
     * outro tipo de valor, como uma lista ou um texto).
     *
     * NOTA (out/2026): criado com o JsonBody (Infrastructure\Http\Request).
     * Antes os controllers usavam
     * invalidFieldValue("request_body", $data, "array"), que para JSON
     * malformado respondia "Field 'request_body' expects array, got NULL".
     * O corpo não vai para o contexto: pode ter senha.
     *
     * @return self
     */
    public static function invalidRequestBody(): self
    {
        return new self(
            "Invalid request body",
            ["The request body must be a valid JSON object"],
            400,
            null,
            ["field" => "request_body"]
        );
    }
}
