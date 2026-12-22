<?php

namespace ActiveCampaign\Customer\Test\Unit\Model;

use ActiveCampaign\Core\Helper\Curl;
use ActiveCampaign\Customer\Model\Config\CronConfig;
use ActiveCampaign\Customer\Model\Customer;
use PHPUnit\Framework\TestCase;

class CustomerTest extends TestCase
{
    private const CUSTOMER_ID = 789;
    private const CONTACT_ID = 123;
    private const ECOM_CUSTOMER_ID = 456;

    /**
     * @var array createContacts() calls as [method, endpoint, data]
     */
    private $calls = [];

    public function testPushesNamesAndPhoneToAContactThatAlreadyExists(): void
    {
        $contactData = $this->contactData();

        $saved = $this->updateCustomer($contactData, self::CONTACT_ID);

        $this->assertSame(
            [Customer::METHOD_PUT, Customer::CONTACT_ENDPOINT . '/' . self::CONTACT_ID, $contactData],
            $this->calls[0],
            'An existing contact must receive the customer first name, last name and phone.'
        );
        $this->assertSame(
            [self::CUSTOMER_ID, CronConfig::SYNCED, self::CONTACT_ID, self::ECOM_CUSTOMER_ID],
            $saved
        );
    }

    public function testCreatesTheContactWhenItDoesNotExistYet(): void
    {
        $contactData = $this->contactData();

        $this->updateCustomer($contactData, 0);

        $this->assertSame(
            [Customer::METHOD, Customer::CONTACT_ENDPOINT, $contactData],
            $this->calls[0]
        );
        $updatedContacts = array_filter(
            $this->calls,
            static function (array $call): bool {
                return strpos($call[1], Customer::CONTACT_ENDPOINT . '/') === 0;
            }
        );
        $this->assertSame([], $updatedContacts, 'A brand new contact must not receive a PUT.');
    }

    /**
     * Runs updateCustomer() with every collaborator mocked so only the given contact status is exercised.
     *
     * @return array The arguments passed to saveResult()
     */
    private function updateCustomer(array $contactData, int $existingContactId): array
    {
        $this->calls = [];
        $saved = [];

        $curl = $this->createMock(Curl::class);
        $curl->method('createContacts')->willReturnCallback(
            function ($method, $endpoint, $data = []) {
                $this->calls[] = [$method, $endpoint, $data];

                return [
                    'success' => true,
                    'status' => 200,
                    'data' => [
                        'contact' => ['id' => self::CONTACT_ID],
                        'ecomCustomer' => ['id' => self::ECOM_CUSTOMER_ID],
                    ],
                ];
            }
        );

        $customer = new class (
            self::CUSTOMER_ID,
            self::ECOM_CUSTOMER_ID,
            $contactData['contact']['email']
        ) {
            private $customerId;
            private $ecomCustomerId;
            private $email;

            public function __construct($customerId, $ecomCustomerId, $email)
            {
                $this->customerId = $customerId;
                $this->ecomCustomerId = $ecomCustomerId;
                $this->email = $email;
            }

            public function getAcContactId()
            {
                return null;
            }

            public function getAcCustomerId()
            {
                return $this->ecomCustomerId;
            }

            public function getId()
            {
                return $this->customerId;
            }

            public function getEmail()
            {
                return $this->email;
            }
        };

        $sut = $this->getMockBuilder(Customer::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['contactBody', 'searchContact', 'getEcomCustomerData', 'saveResult'])
            ->getMock();
        $sut->method('contactBody')->willReturn($contactData);
        $sut->method('getEcomCustomerData')->willReturn($this->ecomCustomerData());
        $sut->method('searchContact')->willReturn($existingContactId);
        $sut->method('saveResult')->willReturnCallback(
            function ($customerId, $syncStatus, $contactId, $ecomCustomerId) use (&$saved) {
                $saved = [$customerId, $syncStatus, $contactId, $ecomCustomerId];
            }
        );

        $property = new \ReflectionProperty(Customer::class, 'curl');
        $property->setAccessible(true);
        $property->setValue($sut, $curl);
        $property = new \ReflectionProperty(Customer::class, 'logger');
        $property->setAccessible(true);
        $property->setValue($sut, new class {
            public function warning($message, array $context = [])
            {
            }

            public function critical($message, array $context = [])
            {
            }
        });

        $sut->updateCustomer($customer);

        return $saved;
    }

    private function contactData(): array
    {
        return [
            'contact' => [
                'email' => 'ana.lopez@example.com',
                'firstName' => 'Ana',
                'lastName' => 'Lopez',
                'phone' => '+1 555 0100',
                'fieldValues' => [],
            ],
        ];
    }

    private function ecomCustomerData(): array
    {
        return [
            'ecomCustomer' => [
                'connectionid' => '1',
                'externalid' => self::CUSTOMER_ID,
                'email' => 'ana.lopez@example.com',
                'acceptsMarketing' => 0,
            ],
        ];
    }
}
