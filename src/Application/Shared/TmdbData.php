<?php

declare(strict_types = 1);

namespace App\Application\Shared;

/**
 * Um objeto do JSON do TMDB, com cada campo lido no tipo que a API devolve.
 *
 * Um campo que não veio, ou que veio com outra forma (uma lista onde devia
 * haver um texto), sai com o valor vazio do tipo pedido: 0, '', false, null ou
 * uma lista vazia. O TMDB pode omitir qualquer um deles, e a página de um filme
 * não deixa de abrir por isso.
 *
 * NOTA (dez/2026): criado para o PHPStan acompanhar o que vem do TMDB. Os
 * UseCases recebiam o array cru e repetiam a conversão campo a campo,
 * (string) ($movie['title'] ?? ''), umas 120 vezes.
 */
final readonly class TmdbData
{
    /**
     * @param array<mixed> $fields
     */
    public function __construct(
        private array $fields,
    ) {
    }

    /**
     * @param string $field
     *
     * @return bool false também quando ele veio null
     */
    public function has(string $field): bool
    {
        return isset($this->fields[$field]);
    }

    /**
     * @param string $field
     *
     * @return bool true também para uma lista vazia
     */
    public function hasList(string $field): bool
    {
        return is_array($this->fields[$field] ?? null);
    }

    /**
     * Os campos que vieram, para o log.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(strval(...), array_keys($this->fields));
    }

    /**
     * @param string $field
     *
     * @return int
     */
    public function int(string $field): int
    {
        return $this->nullableInt($field) ?? 0;
    }

    /**
     * @param string $field
     *
     * @return int|null
     */
    public function nullableInt(string $field): ?int
    {
        $value = $this->fields[$field] ?? null;

        return is_scalar($value) ? (int) $value : null;
    }

    /**
     * @param string $field
     *
     * @return float
     */
    public function float(string $field): float
    {
        $value = $this->fields[$field] ?? null;

        return is_scalar($value) ? (float) $value : 0.0;
    }

    /**
     * @param string $field
     *
     * @return bool
     */
    public function bool(string $field): bool
    {
        return (bool) ($this->fields[$field] ?? false);
    }

    /**
     * @param string $field
     *
     * @return string
     */
    public function string(string $field): string
    {
        return $this->nullableString($field) ?? '';
    }

    /**
     * @param string $field
     *
     * @return string|null
     */
    public function nullableString(string $field): ?string
    {
        $value = $this->fields[$field] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * Um texto em que o TMDB escreve "" para dizer que não tem (external_ids).
     *
     * @param string $field
     *
     * @return non-empty-string|null
     */
    public function filledString(string $field): ?string
    {
        $value = $this->string($field);

        return $value === '' ? null : $value;
    }

    /**
     * Uma lista de números (genre_ids).
     *
     * @param string $field
     *
     * @return list<int>
     */
    public function ints(string $field): array
    {
        return array_map(intval(...), $this->scalars($field));
    }

    /**
     * Uma lista de textos (origin_country).
     *
     * @param string $field
     *
     * @return list<string>
     */
    public function strings(string $field): array
    {
        return array_map(strval(...), $this->scalars($field));
    }

    /**
     * Um objeto dentro deste (belongs_to_collection).
     *
     * @param string $field
     *
     * @return self|null
     */
    public function object(string $field): ?self
    {
        $value = $this->fields[$field] ?? null;

        return is_array($value) ? new self($value) : null;
    }

    /**
     * Uma lista de objetos (results, cast).
     *
     * @param string $field
     *
     * @return list<self>
     */
    public function objects(string $field): array
    {
        return array_map(
            static fn(array $value): self => new self($value),
            array_values(array_filter($this->list($field), is_array(...))),
        );
    }

    /**
     * @param string $field
     *
     * @return list<scalar>
     */
    private function scalars(string $field): array
    {
        return array_values(array_filter($this->list($field), is_scalar(...)));
    }

    /**
     * @param string $field
     *
     * @return array<mixed>
     */
    private function list(string $field): array
    {
        $value = $this->fields[$field] ?? null;

        return is_array($value) ? $value : [];
    }
}
