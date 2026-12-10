<?php
namespace Databowl\Vapi\Tests\Unit;

use Databowl\Vapi\Client;
use Databowl\Vapi\ClientConfig;

/**
 * One fixed signature, so that a change to how the signed string is encoded or ordered can't
 * pass silently. The server checks the HMAC-SHA256 of urldecode(http_build_query($query)), with
 * the query as it is before signature and key are added.
 *
 * EXPECTED_SIGNATURE was computed outside PHP, from PRE_HASH and the key:
 *   printf 'timestamp=1700000000&service=validate&type=email&data[email]=zo\303\253 smith+tag & co@example.test' \
 *     | openssl dgst -sha256 -hmac 'test-private-key'
 */
class SignatureVectorTest extends MockClientTestCase
{
    const QUERY = [
        'timestamp' => 1700000000,
        'service' => 'validate',
        'type' => 'email',
        'data[email]' => "zo\u{00eb} smith+tag & co@example.test",
    ];

    const PRE_HASH = "timestamp=1700000000&service=validate&type=email&data[email]=zo\u{00eb} smith+tag & co@example.test";

    const EXPECTED_SIGNATURE = '765bec9ee0c5495d1c7aa4200ea0c584bbfe16bdbd35cfb244615baaac43fc6a';

    public function testThePreHashStringIsTheDecodedQuery()
    {
        $this->assertSame(self::PRE_HASH, urldecode(http_build_query(self::QUERY)));
        $this->assertSame(self::EXPECTED_SIGNATURE, hash_hmac('sha256', self::PRE_HASH, self::PRIVATE_KEY));
    }

    public function testTheClientSignsTheFixedQuery()
    {
        $client = new class(self::makeConfig(), $this->makeHttpClient([])) extends Client {
            public function sign(array $query)
            {
                return $this->generateAuthenticationSignature($query);
            }
        };

        $this->assertSame(self::EXPECTED_SIGNATURE, $client->sign(self::QUERY));
    }

    public function testTheSignatureUsesTheConfiguredPrivateKey()
    {
        $config = new ClientConfig();
        $config->setPrivateKey('another-private-key');
        $client = new class($config, $this->makeHttpClient([])) extends Client {
            public function sign(array $query)
            {
                return $this->generateAuthenticationSignature($query);
            }
        };

        $this->assertNotSame(self::EXPECTED_SIGNATURE, $client->sign(self::QUERY));
        $this->assertSame(hash_hmac('sha256', self::PRE_HASH, 'another-private-key'), $client->sign(self::QUERY));
    }
}
