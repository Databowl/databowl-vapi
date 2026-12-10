<?php
namespace Databowl\Vapi\Tests\Unit;

use Databowl\Vapi\AbstractResult;
use Databowl\Vapi\Lookups\MobilePaymentTypeResult;
use Databowl\Vapi\Lookups\PafResult;
use Databowl\Vapi\Validators\EmailResult;
use Databowl\Vapi\Validators\HlrResult;
use Databowl\Vapi\Validators\InivioEmailResult;
use Databowl\Vapi\Validators\InivioPhoneResult;
use Databowl\Vapi\Validators\LlvResult;
use PHPUnit\Framework\TestCase;

/**
 * Pins how each result class hydrates from a decoded JSON body: known keys are set, unknown keys
 * are ignored (no dynamic properties), and missing keys keep their defaults.
 */
class ResultsTest extends TestCase
{
    /**
     * @return array
     */
    public function resultOnlyClasses()
    {
        return [
            'EmailResult' => [EmailResult::class, 'true', true],
            'EmailResult invalid' => [EmailResult::class, '"invalid"', 'invalid'],
            'InivioEmailResult' => [InivioEmailResult::class, '"invalid"', 'invalid'],
            'InivioPhoneResult' => [InivioPhoneResult::class, '"live"', 'live'],
            'LlvResult' => [LlvResult::class, '"retry-later"', 'retry-later'],
        ];
    }

    /**
     * @dataProvider resultOnlyClasses
     * @param string $class
     * @param string $resultJson
     * @param mixed $expected
     */
    public function testResultOnlyClasses($class, $resultJson, $expected)
    {
        /** @var AbstractResult $result */
        $result = new $class();
        $result->hydrateFromArray(self::decode('{"result":' . $resultJson . ',"unknown":"ignored","network":"ignored"}'));

        $this->assertInstanceOf(AbstractResult::class, $result);
        $this->assertSame($expected, $result->getResult());
        $this->assertFalse(property_exists($result, 'unknown'));
        $this->assertFalse(property_exists($result, 'network'));

        $empty = new $class();
        $empty->hydrateFromArray([]);
        $this->assertNull($empty->getResult());
    }

    public function testHlrResult()
    {
        $result = new HlrResult();
        $result->hydrateFromArray(self::decode('{"result":"live","network":"Example Mobile","unknown":"ignored"}'));

        $this->assertSame('live', $result->getResult());
        $this->assertSame('Example Mobile', $result->getNetwork());
        $this->assertFalse(property_exists($result, 'unknown'));

        $partial = new HlrResult();
        $partial->hydrateFromArray(self::decode('{"result":"dead"}'));
        $this->assertSame('dead', $partial->getResult());
        $this->assertNull($partial->getNetwork());
    }

    public function testMobilePaymentTypeResult()
    {
        $result = new MobilePaymentTypeResult();
        $result->hydrateFromArray(self::decode('{"result":"PAYG","error":"Example error","unknown":"ignored"}'));

        $this->assertSame(MobilePaymentTypeResult::RESULT_PAYG, $result->getResult());
        $this->assertSame('Example error', $result->getError());
        $this->assertFalse(property_exists($result, 'unknown'));

        $partial = new MobilePaymentTypeResult();
        $partial->hydrateFromArray(self::decode('{"result":"Contract"}'));
        $this->assertSame(MobilePaymentTypeResult::RESULT_CONTRACT, $partial->getResult());
        $this->assertNull($partial->getError());
    }

    /**
     * PafResult reads only the pafAddress object; the top-level result is not set.
     */
    public function testPafResultReadsPafAddress()
    {
        $result = new PafResult();
        $result->hydrateFromArray(self::decode('{
            "result": true,
            "pafAddress": {
                "address1": "1 Example Street",
                "address2": "Example Village",
                "address3": "",
                "address4": null,
                "town": "Example Town",
                "county": "Example County",
                "postcode": "AB1 2CD",
                "premises": [{"number": "1"}, {"number": "2"}],
                "unknown": "ignored"
            },
            "unknown": "ignored"
        }'));

        $this->assertNull($result->getResult());
        $this->assertSame('1 Example Street', $result->getAddress1());
        $this->assertSame('Example Village', $result->getAddress2());
        $this->assertSame('', $result->getAddress3());
        $this->assertNull($result->getAddress4());
        $this->assertSame('Example Town', $result->getTown());
        $this->assertSame('Example County', $result->getCounty());
        $this->assertSame('AB1 2CD', $result->getPostcode());
        $this->assertSame([['number' => '1'], ['number' => '2']], $result->getPremises());
        $this->assertFalse(property_exists($result, 'unknown'));
    }

    public function testPafResultLeavesDefaultsForMissingKeys()
    {
        $result = new PafResult();
        $result->hydrateFromArray(self::decode('{"pafAddress":{"postcode":"AB1 2CD"}}'));

        $this->assertSame('AB1 2CD', $result->getPostcode());
        $this->assertNull($result->getAddress1());
        $this->assertNull($result->getTown());
        $this->assertNull($result->getPremises());
        $this->assertNull($result->getResult());
    }

    /**
     * @return array
     */
    public function pafBodiesWithoutAnAddress()
    {
        return [
            'no pafAddress' => ['{"result":true,"postcode":"AB1 2CD"}'],
            'pafAddress is a string' => ['{"pafAddress":"AB1 2CD"}'],
            'pafAddress is null' => ['{"pafAddress":null}'],
        ];
    }

    /**
     * @dataProvider pafBodiesWithoutAnAddress
     * @param string $json
     */
    public function testPafResultWithoutAnAddressSetsNothing($json)
    {
        $result = new PafResult();
        $result->hydrateFromArray(self::decode($json));

        $this->assertNull($result->getResult());
        $this->assertNull($result->getPostcode());
        $this->assertNull($result->getAddress1());
    }

    /**
     * @param string $json
     * @return array
     */
    private static function decode($json)
    {
        $data = json_decode($json, true);
        self::assertIsArray($data);

        return $data;
    }
}
