<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\Bridge\Elasticsearch;

use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use Elastic\Elasticsearch\Exception\ClientResponseException;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchClientInterface;
use Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchService;
use Locastic\Loggastic\Bridge\Elasticsearch\Query\ElasticsearchExactMatchQuery;
use Locastic\Loggastic\Model\Output\ActivityLog;
use Locastic\Loggastic\Model\Output\CurrentDataTracker;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * The tests use the real Elasticsearch client with an HTTP client that returns prepared responses.
 *
 * @covers \Locastic\Loggastic\Bridge\Elasticsearch\ElasticsearchService
 */
final class ElasticsearchServiceTest extends TestCase
{
    private const FOUND_ONE = '{"hits":{"total":{"value":1,"relation":"eq"},"hits":[{"_id":"abc","_source":{"objectId":"15-b"}}]}}';

    /** @var array<int, array<string, mixed>> the search bodies that the server received */
    private array $receivedBodies = [];

    /** @var array<int, array<string, string>> the query parameters of the URLs that the server received */
    private array $receivedParameters = [];

    public function testASearchWithExactChecksIsSentOneTimeWhenTheServerPermitsThem(): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b']);
        $tracker = new CurrentDataTracker();

        $service = $this->createService([new Response(200, $this->headers(), self::FOUND_ONE)], $tracker);

        self::assertSame($tracker, $service->getItemByQuery('product_current_data_tracker', CurrentDataTracker::class, $body));
        self::assertSame([$body], $this->receivedBodies);
    }

    /**
     * @dataProvider provideErrorsOfAServerThatDoesNotPermitTheExactChecks
     */
    public function testGetItemByQueryRunsAgainWithNoExactChecksWhenTheServerDoesNotPermitThem(string $error): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b']);
        $tracker = new CurrentDataTracker();

        $service = $this->createService([
            new Response(400, $this->headers(), $error),
            new Response(200, $this->headers(), self::FOUND_ONE),
        ], $tracker);

        self::assertSame($tracker, $service->getItemByQuery('product_current_data_tracker', CurrentDataTracker::class, $body));
        self::assertSame([$body, ElasticsearchExactMatchQuery::removeOptionalExactChecks($body)], $this->receivedBodies);
        self::assertArrayNotHasKey('runtime_mappings', $this->receivedBodies[1]);
    }

    /**
     * @dataProvider provideErrorsOfAServerThatDoesNotPermitTheExactChecks
     */
    public function testGetCollectionRunsAgainWithNoExactChecksWhenTheServerDoesNotPermitThem(string $error): void
    {
        $body = ['sort' => ['loggedAt' => 'desc']] + ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b']);
        $activityLog = new ActivityLog();

        $service = $this->createService([
            new Response(400, $this->headers(), $error),
            new Response(200, $this->headers(), self::FOUND_ONE),
        ], $activityLog);

        self::assertSame([$activityLog], $service->getCollection('product_activity_log', ActivityLog::class, $body, 5, 10));
        self::assertSame([$body, ElasticsearchExactMatchQuery::removeOptionalExactChecks($body)], $this->receivedBodies);
        self::assertSame(['loggedAt' => 'desc'], $this->receivedBodies[1]['sort']);
    }

    /**
     * @dataProvider provideErrorsOfAServerThatDoesNotPermitTheExactChecks
     */
    public function testCountCollectionRunsAgainWithNoExactChecksWhenTheServerDoesNotPermitThem(string $error): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b']);

        $service = $this->createService([
            new Response(400, $this->headers(), $error),
            new Response(200, $this->headers(), '{"hits":{"total":{"value":12345,"relation":"eq"},"hits":[]}}'),
        ]);

        self::assertSame(12345, $service->countCollection('product_activity_log', $body));
        self::assertSame([$body, ElasticsearchExactMatchQuery::removeOptionalExactChecks($body)], $this->receivedBodies);
    }

    /**
     * Without "track_total_hits", Elasticsearch stops the count at 10,000.
     */
    public function testCountCollectionAsksForTheExactTotalAndForNoHits(): void
    {
        $service = $this->createService([
            new Response(200, $this->headers(), '{"hits":{"total":{"value":12345,"relation":"eq"},"hits":[]}}'),
        ]);

        self::assertSame(12345, $service->countCollection('product_activity_log', ['query' => ['match_all' => new \stdClass()]]));
        self::assertSame([['size' => '0', 'track_total_hits' => 'true']], $this->receivedParameters);
        self::assertSame([['query' => ['match_all' => []]]], $this->receivedBodies);
    }

    public function testGetCollectionSendsTheLimitAndTheOffset(): void
    {
        $service = $this->createService([new Response(200, $this->headers(), self::FOUND_ONE)], new ActivityLog());

        $service->getCollection('product_activity_log', ActivityLog::class, ['sort' => ['loggedAt' => 'desc']], 5, 10);

        self::assertSame([['from' => '10', 'size' => '5']], $this->receivedParameters);
    }

    /**
     * A caller that must not return more documents than asked uses required
     * exact checks. Its search is not run again with no exact checks.
     *
     * @dataProvider provideErrorsOfAServerThatDoesNotPermitTheExactChecks
     */
    public function testASearchWithRequiredExactChecksIsNotSentAgain(string $error): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['user.username' => 'ana'], exactCheckRequired: true);

        foreach (['getCollection', 'countCollection'] as $method) {
            $service = $this->createService([new Response(400, $this->headers(), $error)]);

            try {
                'getCollection' === $method
                    ? $service->getCollection('product_activity_log', ActivityLog::class, $body)
                    : $service->countCollection('product_activity_log', $body);
                self::fail('The error of the server must go to the caller.');
            } catch (ClientResponseException $exception) {
                self::assertTrue(ElasticsearchExactMatchQuery::isRejectedByServer($exception));
            }

            self::assertSame([$body], $this->receivedBodies, $method);
        }
    }

    /**
     * The error texts of Elasticsearch 8.17 and 9.0.
     *
     * @return iterable<string, array{string}>
     */
    public static function provideErrorsOfAServerThatDoesNotPermitTheExactChecks(): iterable
    {
        yield 'search.allow_expensive_queries: false' => ['{"error":{"root_cause":[{"type":"exception","reason":"queries cannot be executed against runtime fields while [search.allow_expensive_queries] is set to [false]."}],"type":"search_phase_execution_exception","reason":"all shards failed"},"status":400}'];
        yield 'script.allowed_types: none' => ['{"error":{"root_cause":[{"type":"illegal_argument_exception","reason":"cannot execute [inline] scripts"}],"type":"search_phase_execution_exception","reason":"all shards failed"},"status":400}'];
        yield 'script.allowed_contexts: score' => ['{"error":{"root_cause":[{"type":"illegal_argument_exception","reason":"cannot execute scripts using [keyword_field] context"}],"type":"search_phase_execution_exception","reason":"all shards failed"},"status":400}'];
    }

    public function testOtherErrorsOfTheServerAreNotHidden(): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b']);

        $service = $this->createService([
            new Response(404, $this->headers(), '{"error":{"root_cause":[{"type":"index_not_found_exception","reason":"no such index [product_activity_log]"}],"type":"index_not_found_exception"},"status":404}'),
        ]);

        try {
            $service->getCollection('product_activity_log', ActivityLog::class, $body);
            self::fail('The error of the server must go to the caller.');
        } catch (ClientResponseException $exception) {
            self::assertSame(404, $exception->getCode());
        }

        self::assertCount(1, $this->receivedBodies);
    }

    public function testARejectedSearchWithNoExactChecksIsNotSentAgain(): void
    {
        // a runtime field of the application, not of the bundle
        $body = [
            'runtime_mappings' => ['day_of_week' => ['type' => 'keyword', 'script' => ['source' => 'emit("monday")']]],
            'query' => ['term' => ['day_of_week' => 'monday']],
        ];

        $service = $this->createService([
            new Response(400, $this->headers(), '{"error":{"root_cause":[{"type":"illegal_argument_exception","reason":"cannot execute [inline] scripts"}]},"status":400}'),
        ]);

        try {
            $service->getCollection('product_activity_log', ActivityLog::class, $body);
            self::fail('The error of the server must go to the caller.');
        } catch (ClientResponseException $exception) {
            self::assertStringContainsString('cannot execute [inline] scripts', $exception->getMessage());
        }

        self::assertSame([$body], $this->receivedBodies);
    }

    public function testAnErrorOfTheSecondSearchGoesToTheCaller(): void
    {
        $body = ElasticsearchExactMatchQuery::createBody(['objectId' => '15-b']);

        $service = $this->createService([
            new Response(400, $this->headers(), '{"error":{"root_cause":[{"type":"illegal_argument_exception","reason":"cannot execute [inline] scripts"}]},"status":400}'),
            new Response(404, $this->headers(), '{"error":{"root_cause":[{"type":"index_not_found_exception","reason":"no such index"}]},"status":404}'),
        ]);

        try {
            $service->getItemByQuery('product_current_data_tracker', CurrentDataTracker::class, $body);
            self::fail('The error of the second search must go to the caller.');
        } catch (ClientResponseException $exception) {
            self::assertSame(404, $exception->getCode());
        }

        self::assertCount(2, $this->receivedBodies);
    }

    /**
     * @param array<int, ResponseInterface> $responses the responses of the server, in their sequence
     */
    private function createService(array $responses, ?object $denormalized = null): ElasticsearchService
    {
        $this->receivedBodies = [];
        $this->receivedParameters = [];

        $httpClient = new class($responses, $this->receivedBodies, $this->receivedParameters) implements ClientInterface {
            /**
             * @param array<int, ResponseInterface>     $responses
             * @param array<int, array<string, mixed>>  $receivedBodies
             * @param array<int, array<string, string>> $receivedParameters
             */
            public function __construct(private array $responses, private array &$receivedBodies, private array &$receivedParameters)
            {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->receivedBodies[] = json_decode((string) $request->getBody(), true, 512, \JSON_THROW_ON_ERROR);

                parse_str($request->getUri()->getQuery(), $parameters);
                ksort($parameters);
                $this->receivedParameters[] = $parameters;

                $response = array_shift($this->responses);
                if (null === $response) {
                    throw new \LogicException('The test did not prepare a response for this request.');
                }

                return $response;
            }
        };

        $client = ClientBuilder::create()->setHosts(['http://localhost:9200'])->setHttpClient($httpClient)->build();

        $elasticsearchClient = new class($client) implements ElasticsearchClientInterface {
            public function __construct(private readonly Client $client)
            {
            }

            public function getClient(): Client
            {
                return $this->client;
            }
        };

        $denormalizer = $this->createMock(DenormalizerInterface::class);
        $denormalizer->method('denormalize')->willReturn($denormalized);

        return new ElasticsearchService($elasticsearchClient, $this->createMock(NormalizerInterface::class), $denormalizer);
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return ['Content-Type' => 'application/json', 'X-Elastic-Product' => 'Elasticsearch'];
    }
}
