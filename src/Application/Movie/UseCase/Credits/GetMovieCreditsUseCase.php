<?php

declare(strict_types = 1);

namespace App\Application\Movie\UseCase\Credits;

use App\Application\Movie\DTO\Credits\Request\GetMovieCreditsRequest;
use App\Application\Movie\DTO\Credits\Response\GetMovieCreditsResponse;
use App\Application\Movie\DTO\Credits\Response\Model\CastMember;
use App\Application\Movie\DTO\Credits\Response\Model\CrewMember;
use App\Application\Shared\Gateway\MovieDatabaseGatewayInterface;
use App\Application\Shared\RequestValidator;
use App\Application\Shared\TmdbData;
use App\Domain\Exception\BusinessLogicException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Endpoint dedicado para créditos de filme — separado de
 * GetMovieDetailsUseCase. Chama diretamente o TMDB
 * (/movie/{id}/credits), sem buscar detalhes completos do filme antes.
 *
 * NOTA (out/2026): depende da porta MovieDatabaseGatewayInterface (não
 * mais do TmdbApiService) e não tem mais o try/catch das exceções do
 * HttpClient — o adaptador já devolve exceção de domínio (filme
 * inexistente = 404). Passou a enviar `language` e a preencher `message`.
 */
final readonly class GetMovieCreditsUseCase
{
    /**
     * @param \App\Application\Shared\Gateway\MovieDatabaseGatewayInterface $movieDatabaseGateway
     * @param \App\Application\Shared\RequestValidator                      $requestValidator
     * @param \Psr\Log\LoggerInterface                                      $logger
     * @param \Symfony\Contracts\Translation\TranslatorInterface            $translator
     */
    public function __construct(
        private MovieDatabaseGatewayInterface $movieDatabaseGateway,
        private RequestValidator $requestValidator,
        private LoggerInterface $logger,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\Movie\DTO\Credits\Request\GetMovieCreditsRequest $request
     *
     * @return \App\Application\Movie\DTO\Credits\Response\GetMovieCreditsResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\ExternalServiceException
     * @throws \App\Domain\Exception\BusinessLogicException
     */
    public function execute(GetMovieCreditsRequest $request): GetMovieCreditsResponse
    {
        $this->requestValidator->validate(
            $request,
            'movie_credits_request',
            ['movie_id' => $request->movieId],
        );

        $credits = $this->movieDatabaseGateway->getMovieCredits(
            $request->movieId,
            $request->language,
        );

        if (!$credits->has('id')) {
            $this->logger->warning('Movie not found for credits lookup', [
                'movie_id' => $request->movieId,
            ]);

            throw BusinessLogicException::notFound('Movie', $request->movieId);
        }

        $cast = array_map(
            static fn(TmdbData $member): CastMember => new CastMember(
                adult: $member->bool('adult'),
                gender: $member->int('gender'),
                id: $member->int('id'),
                known_for_department: $member->string('known_for_department'),
                name: $member->string('name'),
                original_name: $member->string('original_name'),
                popularity: $member->float('popularity'),
                profile_path: $member->nullableString('profile_path'),
                cast_id: $member->int('cast_id'),
                character: $member->string('character'),
                credit_id: $member->string('credit_id'),
                order: $member->int('order'),
            ),
            $credits->objects('cast'),
        );

        $crew = array_map(
            static fn(TmdbData $member): CrewMember => new CrewMember(
                adult: $member->bool('adult'),
                gender: $member->int('gender'),
                id: $member->int('id'),
                known_for_department: $member->string('known_for_department'),
                name: $member->string('name'),
                original_name: $member->string('original_name'),
                popularity: $member->float('popularity'),
                profile_path: $member->nullableString('profile_path'),
                credit_id: $member->string('credit_id'),
                department: $member->string('department'),
                job: $member->string('job'),
            ),
            $credits->objects('crew'),
        );

        $this->logger->info('Movie credits retrieved successfully', [
            'movie_id' => $request->movieId,
            'cast_count' => count($cast),
            'crew_count' => count($crew),
        ]);

        return GetMovieCreditsResponse::success(
            movieId: $credits->int('id'),
            cast: $cast,
            crew: $crew,
            message: $this->translator->trans(
                'Movie credits retrieved successfully',
            ),
        );
    }
}
