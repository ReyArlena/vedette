<?php

namespace App\Ingest;

/**
 * Parses the newline delimited Sentry envelope format.
 *
 * Layout: an envelope header line, then pairs of item header line and item
 * payload. When an item header carries a "length" the payload is exactly
 * that many bytes (and may contain newlines), otherwise it runs to the next
 * newline or the end of the body.
 */
class EnvelopeParser
{
    public function parse(string $body): Envelope
    {
        $offset = 0;
        $length = strlen($body);

        $headers = $this->decodeHeader($this->readLine($body, $offset), 'envelope');

        $items = [];

        while ($offset < $length) {
            $headerLine = $this->readLine($body, $offset);

            if (trim($headerLine) === '') {
                continue;
            }

            $itemHeaders = $this->decodeHeader($headerLine, 'item');
            $itemLength = $itemHeaders['length'] ?? null;

            if (is_int($itemLength)) {
                if ($itemLength < 0 || $offset + $itemLength > $length) {
                    throw new InvalidEnvelopeException('Envelope item length runs past the end of the body.');
                }

                $payload = substr($body, $offset, $itemLength);
                $offset += $itemLength;

                if ($offset < $length && $body[$offset] === "\n") {
                    $offset++;
                }
            } else {
                $payload = $this->readLine($body, $offset);
            }

            $items[] = new EnvelopeItem($itemHeaders, $payload);
        }

        return new Envelope($headers, $items);
    }

    /**
     * Read up to the next newline and move the offset past it.
     */
    protected function readLine(string $body, int &$offset): string
    {
        $newline = strpos($body, "\n", $offset);

        if ($newline === false) {
            $line = substr($body, $offset);
            $offset = strlen($body);

            return $line;
        }

        $line = substr($body, $offset, $newline - $offset);
        $offset = $newline + 1;

        return $line;
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeHeader(string $line, string $kind): array
    {
        $decoded = json_decode(trim($line), true);

        if (! is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw new InvalidEnvelopeException("Invalid {$kind} header.");
        }

        return $decoded;
    }
}
