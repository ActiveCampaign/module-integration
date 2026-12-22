<?php

namespace ActiveCampaign\Core\Test\Unit\Helper;

use ActiveCampaign\Core\Helper\Redactor;
use PHPUnit\Framework\TestCase;

class RedactorTest extends TestCase
{
    public function testRedactHeadersMasksApiTokenAndKeepsOtherHeaders(): void
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Api-Token' => 'not-a-real-token-0001'
        ];

        $this->assertSame(
            [
                'Content-Type' => 'application/json',
                'Api-Token' => Redactor::MASK
            ],
            Redactor::redactHeaders($headers)
        );
    }

    public function testRedactHeadersDoesNotModifyTheInputArray(): void
    {
        $headers = ['Api-Token' => 'not-a-real-token-0002'];

        Redactor::redactHeaders($headers);

        $this->assertSame('not-a-real-token-0002', $headers['Api-Token']);
    }

    /**
     * @dataProvider headerNameCaseProvider
     */
    public function testRedactHeadersIsCaseInsensitiveOnTheHeaderName(string $name): void
    {
        $this->assertSame(
            [$name => Redactor::MASK],
            Redactor::redactHeaders([$name => 'not-a-real-token-0003'])
        );
    }

    public static function headerNameCaseProvider(): array
    {
        return [
            'lower' => ['api-token'],
            'upper' => ['API-TOKEN'],
            'mixed' => ['aPi-ToKeN'],
        ];
    }

    public function testRedactHeadersLeavesAnEmptyTokenAlone(): void
    {
        $this->assertSame(['Api-Token' => null], Redactor::redactHeaders(['Api-Token' => null]));
        $this->assertSame(['Api-Token' => ''], Redactor::redactHeaders(['Api-Token' => '']));
    }

    public function testRedactHeadersIgnoresNumericKeys(): void
    {
        $this->assertSame(['Api-Token'], Redactor::redactHeaders(['Api-Token']));
    }

    public function testRedactSerializedMasksTheStoredToken(): void
    {
        $stored = json_encode([
            'METHOD' => 'POST',
            'URL' => 'https://example.invalid/api/3/connections',
            'HTTP VERSION' => '1.1',
            'HEADERS' => ['Content-Type' => 'application/json', 'Api-Token' => 'not-a-real-token-0004'],
            'BODY DATA' => ['connection' => ['service' => 'magento2']]
        ]);

        $redacted = Redactor::redactSerialized($stored);

        $this->assertStringNotContainsString('not-a-real-token-0004', $redacted);
        $decoded = json_decode($redacted, true);
        $this->assertSame(Redactor::MASK, $decoded['HEADERS']['Api-Token']);
        $this->assertSame('application/json', $decoded['HEADERS']['Content-Type']);
        $this->assertSame(['connection' => ['service' => 'magento2']], $decoded['BODY DATA']);
    }

    public function testRedactSerializedChangesNothingElse(): void
    {
        $stored = '{"URL":"https:\/\/example.invalid","HEADERS":{"api-token" : "abc\"def"},"BODY DATA":"x"}';

        $this->assertSame(
            '{"URL":"https:\/\/example.invalid","HEADERS":{"api-token" : "' . Redactor::MASK . '"},"BODY DATA":"x"}',
            Redactor::redactSerialized($stored)
        );
    }

    public function testRedactSerializedIsIdempotent(): void
    {
        $once = Redactor::redactSerialized('{"HEADERS":{"Api-Token":"not-a-real-token-0005"}}');

        $this->assertSame($once, Redactor::redactSerialized($once));
    }

    public function testRedactSerializedLeavesNullTokenAndUnrelatedTextAlone(): void
    {
        $stored = '{"HEADERS":{"Api-Token":null},"BODY DATA":"Api-Token mentioned in text"}';

        $this->assertSame($stored, Redactor::redactSerialized($stored));
    }

    public function testRedactSerializedFailsClosedWhenTheRegularExpressionFails(): void
    {
        $jit = ini_get('pcre.jit');
        $backtrackLimit = ini_get('pcre.backtrack_limit');
        // Forces preg_replace() to return null
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');
        try {
            $result = Redactor::redactSerialized('{"HEADERS":{"Api-Token":"not-a-real-token-0006"}}');
        } finally {
            ini_set('pcre.jit', $jit);
            ini_set('pcre.backtrack_limit', $backtrackLimit);
        }

        $this->assertSame(Redactor::REDACTION_FAILED, $result);
    }
}
