<?php
namespace Databowl\Vapi\Tests\Unit;

use Databowl\Vapi\ClientConfig;
use PHPUnit\Framework\TestCase;

class ClientConfigTest extends TestCase
{
    public function testDefaults()
    {
        $config = new ClientConfig();

        $this->assertSame('vapi', $config->getInstance());
        $this->assertSame('https://%s.databowl.com/api/v1/validation', $config->getBaseUrl());
        $this->assertNull($config->getPublicKey());
        $this->assertNull($config->getPrivateKey());
    }

    public function testCreateFromArraySetsKnownKeysAndIgnoresOthers()
    {
        $config = ClientConfig::createFromArray([
            'instance' => 'vapi-test',
            'baseUrl' => 'https://%s.example.test/api/v1/validation',
            'publicKey' => 'test-public-key',
            'privateKey' => 'test-private-key',
            'unknown' => 'ignored',
        ]);

        $this->assertInstanceOf(ClientConfig::class, $config);
        $this->assertSame('vapi-test', $config->getInstance());
        $this->assertSame('https://%s.example.test/api/v1/validation', $config->getBaseUrl());
        $this->assertSame('test-public-key', $config->getPublicKey());
        $this->assertSame('test-private-key', $config->getPrivateKey());
        $this->assertFalse(property_exists($config, 'unknown'));
    }

    public function testCreateFromArrayKeepsDefaultsForMissingKeys()
    {
        $config = ClientConfig::createFromArray(['publicKey' => 'test-public-key']);

        $this->assertSame('vapi', $config->getInstance());
        $this->assertSame('https://%s.databowl.com/api/v1/validation', $config->getBaseUrl());
        $this->assertSame('test-public-key', $config->getPublicKey());
        $this->assertNull($config->getPrivateKey());
    }

    /**
     * The keys a consumer passes: a null instance overwrites the 'vapi' default.
     */
    public function testHydrateFromArrayWithTheConsumerKeys()
    {
        $config = new ClientConfig();

        $config->hydrateFromArray([
            'instance' => null,
            'baseUrl' => 'https://vapi.example.test/api/v1/validation',
            'publicKey' => null,
            'privateKey' => null,
        ]);

        $this->assertNull($config->getInstance());
        $this->assertSame('https://vapi.example.test/api/v1/validation', $config->getBaseUrl());
        $this->assertNull($config->getPublicKey());
        $this->assertNull($config->getPrivateKey());
    }

    public function testSetters()
    {
        $config = new ClientConfig();

        $config->setInstance('vapi-test');
        $config->setBaseUrl('https://%s.example.test/');
        $config->setPublicKey('test-public-key');
        $config->setPrivateKey('test-private-key');

        $this->assertSame('vapi-test', $config->getInstance());
        $this->assertSame('https://%s.example.test/', $config->getBaseUrl());
        $this->assertSame('test-public-key', $config->getPublicKey());
        $this->assertSame('test-private-key', $config->getPrivateKey());
    }
}
