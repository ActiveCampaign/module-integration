<?php

namespace ActiveCampaign\Core\Helper;

/**
 * Masks credentials before request data is stored in the sync log or written to the debug log.
 *
 * Has no dependencies, so the Curl helper and the SyncLog data patch share one definition of
 * what is sensitive.
 */
class Redactor
{
    public const MASK = '******';

    /**
     * Stored in place of a serialised request that could not be redacted, so the token is never kept
     */
    public const REDACTION_FAILED = '{"REDACTED":"request could not be redacted"}';

    /**
     * Header names whose values are masked, lower case
     */
    private const SENSITIVE_HEADERS = ['api-token'];

    /**
     * Return a copy of the headers with sensitive values masked, keeping every header name.
     *
     * @param array $headers
     *
     * @return array
     */
    public static function redactHeaders(array $headers): array
    {
        foreach ($headers as $name => $value) {
            if (is_string($name)
                && in_array(strtolower($name), self::SENSITIVE_HEADERS, true)
                && $value !== null
                && $value !== ''
            ) {
                $headers[$name] = self::MASK;
            }
        }

        return $headers;
    }

    /**
     * Mask sensitive header values inside a JSON-serialised request, as stored in sync_log.request.
     *
     * Rewrites only the matched values, so the rest of the stored text is left byte for byte. If the
     * regular expression fails, returns REDACTION_FAILED rather than the unredacted text.
     *
     * @param string $serialized
     *
     * @return string
     */
    public static function redactSerialized(string $serialized): string
    {
        foreach (self::SENSITIVE_HEADERS as $header) {
            $pattern = '/("' . preg_quote($header, '/') . '"\s*:\s*)"(?:[^"\\\\]++|\\\\.)*+"/i';
            $result = preg_replace($pattern, '$1"' . self::MASK . '"', $serialized);
            if ($result === null) {
                return self::REDACTION_FAILED;
            }
            $serialized = $result;
        }

        return $serialized;
    }
}
