<?php

declare(strict_types = 1);

namespace App\Application\Person\DTO\Details\Response;

use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * Resposta do GetPersonDetailsUseCase: o `data` de
 * GET /person/{personId}/details.
 *
 * Campos do TMDB + os derivados que o UseCase calcula (URLs da foto em
 * três tamanhos, biografia formatada, idade, is_alive, gênero por extenso,
 * anos e datas formatadas de nascimento e morte).
 *
 * NOTA (ago/2026): movieCredits/tvCredits/images/externalIds e todos os
 * métodos/propriedades computadas relacionados foram removidos. Movie
 * credits ganhou endpoint dedicado.
 *
 * NOTA (out/2026):
 * - Movido de DTO/Details/ para DTO/Details/Response/, espelhando o
 *   módulo Movie. tvCredits, images e externalIds viraram endpoints
 *   próprios (GetPersonTvCredits, GetPersonImages, GetPersonExternalIds).
 * - As propriedades públicas (fora as #[Ignore]) SÃO o `data` da
 *   resposta, como em GetMovieDetailsResponse: os campos da pessoa vêm
 *   direto em `data`. Antes o JSON real vinha do toArray() —
 *   {"success", "message", "errors": [], "data": {"person": {...}}}, com
 *   a pessoa num nível a mais — e o Swagger mostrava outra coisa.
 * - Saíram success/errors e failure(): validação, pessoa inexistente e
 *   falha do TMDB agora são exceções (400/404/502/503 pelo
 *   ExceptionListener). Antes viravam "success": false com status 400 —
 *   inclusive pessoa inexistente e TMDB fora do ar.
 * - Saíram as propriedades virtuais (personName, personAge, isPersonAlive,
 *   asArray...) e os getters de compatibilidade: repetiam campos que já
 *   estão em `data`.
 *
 * @phpstan-type PersonDetails array{
 *     id: int, name: string, biography: string, birthday: string|null, deathday: string|null,
 *     place_of_birth: string|null, profile_path: string|null, known_for_department: string|null, popularity: float,
 *     gender: int, adult: bool, also_known_as: list<string>, homepage: string|null, imdb_id: string|null,
 *     profile_url: string|null, profile_large_url: string|null, profile_original_url: string|null,
 *     formatted_biography: string|null, age: int|null, is_alive: bool, gender_display: string, birth_year: int|null,
 *     death_year: int|null, formatted_birth_date: string|null, formatted_death_date: string|null
 * }
 */
final class GetPersonDetailsResponse {
    /**
     * @param int          $id
     * @param string       $name
     * @param string       $biography
     * @param string|null  $birthday             "YYYY-MM-DD"
     * @param string|null  $deathday             "YYYY-MM-DD"
     * @param string|null  $place_of_birth
     * @param string|null  $profile_path
     * @param string|null  $known_for_department "Acting", "Directing"...
     * @param float        $popularity
     * @param int          $gender               0 não informado, 1 feminino, 2 masculino, 3 não binário
     * @param bool         $adult
     * @param list<string> $also_known_as
     * @param string|null  $homepage
     * @param string|null  $imdb_id
     * @param string|null  $profile_url          foto em w185
     * @param string|null  $profile_large_url    foto em w500
     * @param string|null  $profile_original_url foto no tamanho original
     * @param string|null  $formatted_biography  biografia sem linhas em branco repetidas
     * @param int|null     $age                  idade hoje, ou ao morrer
     * @param bool         $is_alive
     * @param string       $gender_display       gênero por extenso (traduzido)
     * @param int|null     $birth_year
     * @param int|null     $death_year
     * @param string|null  $formatted_birth_date "January 2, 1963"
     * @param string|null  $formatted_death_date
     * @param string|null  $message
     */
    public function __construct(
        public private(set) int $id = 0 {
            /** @return int */
            get => $this->id;
        },

        public private(set) string $name = '' {
            /** @return string */
            get => $this->name;
        },

        public private(set) string $biography = '' {
            /** @return string */
            get => $this->biography;
        },

        public private(set) ?string $birthday = null {
            /** @return string|null */
            get => $this->birthday;
        },

        public private(set) ?string $deathday = null {
            /** @return string|null */
            get => $this->deathday;
        },

        public private(set) ?string $place_of_birth = null {
            /** @return string|null */
            get => $this->place_of_birth;
        },

        public private(set) ?string $profile_path = null {
            /** @return string|null */
            get => $this->profile_path;
        },

        public private(set) ?string $known_for_department = null {
            /** @return string|null */
            get => $this->known_for_department;
        },

        public private(set) float $popularity = 0.0 {
            /** @return float */
            get => $this->popularity;
        },

        public private(set) int $gender = 0 {
            /** @return int */
            get => $this->gender;
        },

        public private(set) bool $adult = false {
            /** @return bool */
            get => $this->adult;
        },

        public private(set) array $also_known_as = [] {
            /** @return list<string> */
            get => $this->also_known_as;
        },

        public private(set) ?string $homepage = null {
            /** @return string|null */
            get => $this->homepage;
        },

        public private(set) ?string $imdb_id = null {
            /** @return string|null */
            get => $this->imdb_id;
        },

        public private(set) ?string $profile_url = null {
            /** @return string|null */
            get => $this->profile_url;
        },

        public private(set) ?string $profile_large_url = null {
            /** @return string|null */
            get => $this->profile_large_url;
        },

        public private(set) ?string $profile_original_url = null {
            /** @return string|null */
            get => $this->profile_original_url;
        },

        public private(set) ?string $formatted_biography = null {
            /** @return string|null */
            get => $this->formatted_biography;
        },

        public private(set) ?int $age = null {
            /** @return int|null */
            get => $this->age;
        },

        public private(set) bool $is_alive = true {
            /** @return bool */
            get => $this->is_alive;
        },

        public private(set) string $gender_display = '' {
            /** @return string */
            get => $this->gender_display;
        },

        public private(set) ?int $birth_year = null {
            /** @return int|null */
            get => $this->birth_year;
        },

        public private(set) ?int $death_year = null {
            /** @return int|null */
            get => $this->death_year;
        },

        public private(set) ?string $formatted_birth_date = null {
            /** @return string|null */
            get => $this->formatted_birth_date;
        },

        public private(set) ?string $formatted_death_date = null {
            /** @return string|null */
            get => $this->formatted_death_date;
        },

        // NOTA: message é o "envelope" da resposta — o
        // GetPersonDetailsOutput já expõe `message` no nível dele, então
        // #[Ignore] evita que ele apareça repetido dentro de `data`.
        #[Ignore]
        public private(set) ?string $message = null {
            /** @return string|null */
            get => $this->message;
        },
    ) {
    }

    /**
     * NOTA (dez/2026): os campos chegam prontos do UseCase, com o tipo de cada
     * um (PersonDetails, no topo da classe), e entram pelo nome.
     *
     * @param PersonDetails $personDetails
     * @param string|null   $message
     *
     * @return self
     */
    public static function success(
        array $personDetails,
        ?string $message = null,
    ): self {
        return new self(...$personDetails, message: $message);
    }
}
