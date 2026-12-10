<?php
namespace Databowl\Vapi\Tests\Unit;

use Databowl\Vapi\Contracts\IsRequest;
use Databowl\Vapi\Lookups\MobilePaymentType;
use Databowl\Vapi\Lookups\MobilePaymentTypeResult;
use Databowl\Vapi\Lookups\Paf;
use Databowl\Vapi\Lookups\PafResult;
use Databowl\Vapi\Validators\Email;
use Databowl\Vapi\Validators\EmailResult;
use Databowl\Vapi\Validators\Hlr;
use Databowl\Vapi\Validators\HlrResult;
use Databowl\Vapi\Validators\InivioEmail;
use Databowl\Vapi\Validators\InivioEmailResult;
use Databowl\Vapi\Validators\InivioPhone;
use Databowl\Vapi\Validators\InivioPhoneResult;
use Databowl\Vapi\Validators\Llv;
use Databowl\Vapi\Validators\LlvResult;

/**
 * Pins each request class: its service, type, parameters (keys, order and defaults) and result
 * class, and the query it produces when sent.
 */
class RequestsTest extends MockClientTestCase
{
    /**
     * @return array
     */
    public function requests()
    {
        return [
            'Email' => [
                function () {
                    $request = new Email();
                    $request->setEmail('someone@example.test');

                    return $request;
                },
                'validate', 'email', ['email' => 'someone@example.test'], EmailResult::class,
            ],
            'Hlr' => [
                function () {
                    $request = new Hlr();
                    $request->setMobile('07700900123');

                    return $request;
                },
                'validate', 'hlr', ['mobile' => '07700900123', 'country' => 'GB'], HlrResult::class,
            ],
            'Hlr with a country' => [
                function () {
                    $request = new Hlr();
                    $request->setCountry('IE');
                    $request->setMobile('0851234567');

                    return $request;
                },
                'validate', 'hlr', ['mobile' => '0851234567', 'country' => 'IE'], HlrResult::class,
            ],
            'InivioEmail' => [
                function () {
                    $request = new InivioEmail();
                    $request->setEmail('someone@example.test');

                    return $request;
                },
                'validate', 'inivio_email', ['email' => 'someone@example.test'], InivioEmailResult::class,
            ],
            'InivioPhone' => [
                function () {
                    $request = new InivioPhone();
                    $request->setPhone('01632960001');

                    return $request;
                },
                'validate', 'inivio_phone', ['phone' => '01632960001'], InivioPhoneResult::class,
            ],
            'Llv' => [
                function () {
                    $request = new Llv();
                    $request->setPhone('01632960001');

                    return $request;
                },
                'validate', 'llv', ['phone' => '01632960001', 'country' => 'GB'], LlvResult::class,
            ],
            'Llv with a country' => [
                function () {
                    $request = new Llv();
                    $request->setCountry('IE');
                    $request->setPhone('016123456');

                    return $request;
                },
                'validate', 'llv', ['phone' => '016123456', 'country' => 'IE'], LlvResult::class,
            ],
            'Paf' => [
                function () {
                    $request = new Paf();
                    $request->setPostcode('AB1 2CD');

                    return $request;
                },
                'lookup', 'paf', ['postcode' => 'AB1 2CD'], PafResult::class,
            ],
            'MobilePaymentType' => [
                function () {
                    $request = new MobilePaymentType();
                    $request->setMobile('07700900123');
                    $request->setNetwork('Example Mobile');

                    return $request;
                },
                'lookup', 'mobile_payment_type', ['mobile' => '07700900123', 'network' => 'Example Mobile'],
                MobilePaymentTypeResult::class,
            ],
            'MobilePaymentType without a network' => [
                function () {
                    $request = new MobilePaymentType();
                    $request->setMobile('07700900123');

                    return $request;
                },
                'lookup', 'mobile_payment_type', ['mobile' => '07700900123', 'network' => null],
                MobilePaymentTypeResult::class,
            ],
        ];
    }

    /**
     * @dataProvider requests
     * @param callable $make
     * @param string $service
     * @param string $type
     * @param array $parameters
     * @param string $resultClass
     */
    public function testRequestShape(callable $make, $service, $type, array $parameters, $resultClass)
    {
        /** @var IsRequest $request */
        $request = $make();

        $this->assertInstanceOf(IsRequest::class, $request);
        $this->assertSame($service, $request->getService());
        $this->assertSame($type, $request->getType());
        $this->assertSame($parameters, $request->getParameters());
        $this->assertSame($resultClass, get_class($request->getResultObject()));
    }

    /**
     * @dataProvider requests
     * @param callable $make
     * @param string $service
     * @param string $type
     * @param array $parameters
     * @param string $resultClass
     */
    public function testSendingTheRequest(callable $make, $service, $type, array $parameters, $resultClass)
    {
        $client = $this->makeClient([self::json(['result' => 'test-result'])]);

        $result = $client->sendRequest($make());

        $this->assertSame($resultClass, get_class($result));

        // http_build_query() leaves out null values, so a null parameter isn't sent.
        $expected = ['service' => $service, 'type' => $type];
        foreach ($parameters as $key => $value) {
            if ($value !== null) {
                $expected['data[' . $key . ']'] = $value;
            }
        }
        $query = $this->sentQuery();
        unset($query['timestamp'], $query['signature'], $query['key']);
        $this->assertSame($expected, $query);
    }
}
