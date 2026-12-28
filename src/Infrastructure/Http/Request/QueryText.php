<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request;

use Symfony\Component\HttpFoundation\Request;

/**
 * Um texto opcional da URL (?language=, ?region=):
 *
 *     new GetPopularMoviesRequest(
 *         page: $request->query->getInt("page", 1),
 *         language: QueryText::optional($request, "language"),
 *     );
 *
 * Ausente ou vazio é null: vale o padrão de quem recebe. Os outros tipos o
 * InputBag do Symfony já lê (getInt, getBoolean).
 *
 * NOTA (dez/2026): era `$request->query->get("language") ?: null` em cada
 * controller. No PHP o texto "0" também conta como vazio: ?language=0
 * respondia no idioma padrão, e não com o 400 dos outros idiomas inválidos.
 */
final class QueryText
{
    /**
     * @param \Symfony\Component\HttpFoundation\Request $request
     * @param string                                    $name
     *
     * @return string|null
     *
     * @throws \Symfony\Component\HttpFoundation\Exception\BadRequestException uma lista no lugar do texto (?language[]=)
     */
    public static function optional(Request $request, string $name): ?string
    {
        $value = $request->query->getString($name);

        return $value === "" ? null : $value;
    }
}
