<?php
namespace Databowl\Vapi\Tests\Unit;

use Databowl\Vapi\Client;
use Databowl\Vapi\ClientConfig;
use Databowl\Vapi\Contracts\IsRequest;
use Databowl\Vapi\Exceptions\ResponseException;
use Databowl\Vapi\Validators\Email;
use Databowl\Vapi\Validators\EmailResult;
use Databowl\Vapi\Validators\Hlr;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Psr7\Response;

/**
 * Pins the request Client sends: a GET to the base URI with no path, the query keys and their
 * order, the HMAC signature and the public key, and what happens with a bad response.
 */
class ClientTest extends MockClientTestCase
{
    const AWKWARD_EMAIL = "zo\u{00eb} smith+tag & co@example.test";

    public function testSendsAGetToTheBaseUriWithNoPath()
    {
        $client = $this->makeClient([self::json(['result' => true])]);
        $request = new Email();
        $request->setEmail('someone@example.test');

        $client->sendRequest($request);

        $this->assertCount(1, $this->history);
        $sent = $this->sentRequest();
        $this->assertSame('GET', $sent->getMethod());
        $this->assertSame(self::BASE_URI, (string) $sent->getUri()->withQuery(''));
        $this->assertSame('', (string) $sent->getBody());
    }

    public function testQueryKeysAreInTodaysOrder()
    {
        $client = $this->makeClient([self::json(['result' => 'live'])]);
        $request = new Hlr();
        $request->setMobile('07700 900123');
        $request->setCountry('IE');

        $before = time();
        $client->sendRequest($request);
        $after = time();

        $query = $this->sentQuery();
        $this->assertSame(
            ['timestamp', 'service', 'type', 'data[mobile]', 'data[country]', 'signature', 'key'],
            array_keys($query)
        );
        $this->assertMatchesRegularExpression('/^\d+$/', $query['timestamp']);
        $this->assertGreaterThanOrEqual($before, (int) $query['timestamp']);
        $this->assertLessThanOrEqual($after, (int) $query['timestamp']);
        $this->assertSame('validate', $query['service']);
        $this->assertSame('hlr', $query['type']);
        $this->assertSame('07700 900123', $query['data[mobile]']);
        $this->assertSame('IE', $query['data[country]']);
        $this->assertSame(self::PUBLIC_KEY, $query['key']);
    }

    public function testDataKeysFollowTheRequestsParameterOrder()
    {
        $client = $this->makeClient([self::json(['result' => true])]);

        $client->sendRequest(self::stubRequest(['zeta' => 'z', 'alpha' => 'a', 'mid' => 'm']));

        $this->assertSame(
            ['timestamp', 'service', 'type', 'data[zeta]', 'data[alpha]', 'data[mid]', 'signature', 'key'],
            array_keys($this->sentQuery())
        );
    }

    public function testSignatureIsAnHmacOfTheDecodedQueryBeforeSignatureAndKey()
    {
        $client = $this->makeClient([self::json(['result' => true])]);
        $request = new Email();
        $request->setEmail(self::AWKWARD_EMAIL);

        $client->sendRequest($request);

        $query = $this->sentQuery();
        $this->assertSame(self::AWKWARD_EMAIL, $query['data[email]']);
        $signed = $query;
        unset($signed['signature'], $signed['key']);
        $expected = hash_hmac('SHA256', urldecode(http_build_query($signed)), self::PRIVATE_KEY);
        $this->assertSame($expected, $query['signature']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $query['signature']);
    }

    public function testQueryStringOnTheWire()
    {
        $client = $this->makeClient([self::json(['result' => true])]);
        $request = new Email();
        $request->setEmail(self::AWKWARD_EMAIL);

        $client->sendRequest($request);

        $query = $this->sentQuery();
        $this->assertSame(
            'timestamp=' . $query['timestamp']
                . '&service=validate&type=email'
                . '&data%5Bemail%5D=zo%C3%AB%20smith%2Btag%20%26%20co%40example.test'
                . '&signature=' . $query['signature']
                . '&key=test-public-key',
            $this->sentRequest()->getUri()->getQuery()
        );
    }

    public function testANullParameterIsLeftOutOfTheQueryAndTheSignature()
    {
        $client = $this->makeClient([self::json(['result' => true])]);

        $client->sendRequest(self::stubRequest(['first' => 'one', 'empty' => null, 'last' => 'two']));

        $query = $this->sentQuery();
        $this->assertSame(
            ['timestamp', 'service', 'type', 'data[first]', 'data[last]', 'signature', 'key'],
            array_keys($query)
        );
        $signed = $query;
        unset($signed['signature'], $signed['key']);
        $this->assertSame(
            hash_hmac('SHA256', urldecode(http_build_query($signed)), self::PRIVATE_KEY),
            $query['signature']
        );
    }

    public function testReturnsTheHydratedResult()
    {
        $client = $this->makeClient([self::json(['result' => 'invalid'])]);
        $request = new Email();
        $request->setEmail('someone@example.test');

        $result = $client->sendRequest($request);

        $this->assertInstanceOf(EmailResult::class, $result);
        $this->assertSame('invalid', $result->getResult());
    }

    public function testSetKeysReplacesBothKeys()
    {
        $config = ClientConfig::createFromArray([
            'baseUrl' => self::BASE_URI,
            'privateKey' => 'old-private-key',
            'publicKey' => 'old-public-key',
        ]);
        $client = $this->makeClient([self::json(['result' => true])], $config);

        $client->setKeys('new-private-key', 'new-public-key');

        $this->assertSame('new-private-key', $config->getPrivateKey());
        $this->assertSame('new-public-key', $config->getPublicKey());

        $request = new Email();
        $request->setEmail('someone@example.test');
        $client->sendRequest($request);

        $query = $this->sentQuery();
        $this->assertSame('new-public-key', $query['key']);
        $signed = $query;
        unset($signed['signature'], $signed['key']);
        $this->assertSame(
            hash_hmac('SHA256', urldecode(http_build_query($signed)), 'new-private-key'),
            $query['signature']
        );
    }

    /**
     * The config a consumer passes: no instance, a base URL without %s, and no keys until
     * setKeys() is called with the keys for the request.
     */
    public function testConsumerConfigWithKeysSetLater()
    {
        $config = new ClientConfig();
        $config->hydrateFromArray([
            'instance' => null,
            'baseUrl' => self::BASE_URI,
            'publicKey' => null,
            'privateKey' => null,
        ]);
        $client = $this->makeClient([self::json(['result' => true])], $config);
        $client->setKeys(self::PRIVATE_KEY, self::PUBLIC_KEY);

        $request = new Email();
        $request->setEmail('someone@example.test');
        $client->sendRequest($request);

        $query = $this->sentQuery();
        $this->assertSame(self::PUBLIC_KEY, $query['key']);
        $signed = $query;
        unset($signed['signature'], $signed['key']);
        $this->assertSame(
            hash_hmac('SHA256', urldecode(http_build_query($signed)), self::PRIVATE_KEY),
            $query['signature']
        );
    }

    /**
     * @return array
     */
    public function undecodableBodies()
    {
        return [
            'not JSON' => ['<html>Bad gateway</html>'],
            'empty' => [''],
            'JSON null' => ['null'],
        ];
    }

    /**
     * @dataProvider undecodableBodies
     * @param string $body
     */
    public function testAnUndecodableBodyThrowsResponseException($body)
    {
        $client = $this->makeClient([new Response(200, [], $body)]);
        $request = new Email();
        $request->setEmail('someone@example.test');

        try {
            $client->sendRequest($request);
            $this->fail('No ResponseException was thrown');
        } catch (ResponseException $e) {
            $this->assertSame('Failed to decode response contents', $e->getMessage());
            $this->assertSame(0, $e->getCode());
        }
    }

    public function testA4xxThrowsGuzzlesClientException()
    {
        $client = $this->makeClient([self::json(['result' => 'error'], 400)]);
        $request = new Email();
        $request->setEmail('someone@example.test');

        try {
            $client->sendRequest($request);
            $this->fail('No ClientException was thrown');
        } catch (ClientException $e) {
            $this->assertSame(400, $e->getResponse()->getStatusCode());
        }
    }

    public function testA5xxThrowsGuzzlesServerException()
    {
        $client = $this->makeClient([new Response(503, [], 'Unavailable')]);
        $request = new Email();
        $request->setEmail('someone@example.test');

        try {
            $client->sendRequest($request);
            $this->fail('No ServerException was thrown');
        } catch (ServerException $e) {
            $this->assertSame(503, $e->getResponse()->getStatusCode());
        }
    }

    public function testBaseUriIsTheBaseUrlWithTheInstance()
    {
        $config = ClientConfig::createFromArray([
            'baseUrl' => 'https://%s.example.test/api/v1/validation',
            'instance' => 'vapi-test',
        ]);

        $this->assertSame('https://vapi-test.example.test/api/v1/validation', self::baseUriOf(new Client($config)));
    }

    public function testBaseUriUsesTheDefaultInstance()
    {
        $config = ClientConfig::createFromArray(['baseUrl' => 'https://%s.example.test/api/v1/validation']);

        $this->assertSame('https://vapi.example.test/api/v1/validation', self::baseUriOf(new Client($config)));
    }

    public function testBaseUriWithoutAPlaceholderIgnoresTheInstance()
    {
        $config = ClientConfig::createFromArray([
            'baseUrl' => 'https://vapi.example.test/api/v1/validation',
            'instance' => 'ignored',
        ]);

        $this->assertSame('https://vapi.example.test/api/v1/validation', self::baseUriOf(new Client($config)));
    }

    public function testBaseUriForTheConsumerConfig()
    {
        $config = new ClientConfig();
        $config->hydrateFromArray([
            'instance' => null,
            'baseUrl' => 'https://vapi.example.test/api/v1/validation',
            'publicKey' => null,
            'privateKey' => null,
        ]);

        $this->assertSame('https://vapi.example.test/api/v1/validation', self::baseUriOf(new Client($config)));
    }

    public function testSetInstanceAfterConstructionDoesNotChangeTheBaseUri()
    {
        $config = ClientConfig::createFromArray([
            'baseUrl' => 'https://%s.example.test/api/v1/validation',
            'instance' => 'first',
        ]);
        $client = new Client($config);

        $config->setInstance('second');

        $this->assertSame('second', $config->getInstance());
        $this->assertSame('https://first.example.test/api/v1/validation', self::baseUriOf($client));
    }

    /**
     * The base_uri of the Guzzle client that Client builds when it isn't given one.
     *
     * @param Client $client
     * @return string
     */
    private static function baseUriOf(Client $client)
    {
        $property = new \ReflectionProperty(Client::class, 'httpClient');
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        $httpClient = $property->getValue($client);
        self::assertInstanceOf(GuzzleClient::class, $httpClient);

        return (string) $httpClient->getConfig('base_uri');
    }

    /**
     * @param array $parameters
     * @return IsRequest
     */
    private static function stubRequest(array $parameters)
    {
        return new class($parameters) implements IsRequest {
            private $parameters;

            public function __construct(array $parameters)
            {
                $this->parameters = $parameters;
            }

            public function getService()
            {
                return 'validate';
            }

            public function getType()
            {
                return 'stub';
            }

            public function getParameters()
            {
                return $this->parameters;
            }

            public function getResultObject()
            {
                return new EmailResult();
            }
        };
    }
}
