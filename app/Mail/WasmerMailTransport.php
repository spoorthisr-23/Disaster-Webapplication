<?php

namespace App\Mail;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;

class WasmerMailTransport extends AbstractTransport
{
    public function __construct(
        private readonly string $url,
        private readonly string $token,
        private readonly string $sender,
        private readonly int $timeout = 15,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $url = trim($this->url);
        $token = trim($this->token);
        $sender = trim($this->sender);

        if ($url === '' || str_starts_with($url, '${')) {
            throw new TransportException('Wasmer Mail API URL (SENDMAIL_API_URL) is not configured.');
        }

        if ($token === '' || str_starts_with($token, '${')) {
            throw new TransportException('Wasmer Mail API token (SENDMAIL_API_TOKEN) is not configured.');
        }

        if ($sender === '' || str_starts_with($sender, '${')) {
            throw new TransportException('Wasmer Mail API sender (SENDMAIL_API_SENDER) is not configured.');
        }

        $recipients = array_values(array_unique(array_filter(array_map(
            static fn (Address $address): string => trim($address->getAddress()),
            $message->getEnvelope()->getRecipients()
        ))));

        if ($recipients === []) {
            throw new TransportException('No recipient addresses were provided for Wasmer Mail delivery.');
        }

        $queryPairs = ['sender=' . rawurlencode($sender)];
        foreach ($recipients as $recipient) {
            $queryPairs[] = 'recipients=' . rawurlencode($recipient);
        }

        $separator = str_contains($url, '?') ? '&' : '?';
        $endpoint = $url . $separator . implode('&', $queryPairs);

        $rawEmail = $this->normalizeRfc822LineEndings(
            $this->rewriteFromHeader($message->toString(), $sender)
        );

        try {
            $response = Http::timeout(max(5, $this->timeout))
                ->withToken($token)
                ->withBody($rawEmail, 'message/rfc822')
                ->post($endpoint);
        } catch (\Throwable $e) {
            throw new TransportException('Wasmer Mail API transport error: ' . $e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            $bodySnippet = mb_substr(trim($response->body()), 0, 200);
            throw new TransportException(sprintf(
                'Wasmer Mail API request failed with status %d%s',
                $response->status(),
                $bodySnippet !== '' ? ": {$bodySnippet}" : '.'
            ));
        }
    }

    public function __toString(): string
    {
        return 'wasmer';
    }

    private function rewriteFromHeader(string $rawEmail, string $sender): string
    {
        $split = preg_split("/(\r\n\r\n|\n\n|\r\r)/", $rawEmail, 2, PREG_SPLIT_DELIM_CAPTURE);
        if (! is_array($split) || count($split) < 3) {
            return "From: {$sender}\r\n\r\n{$rawEmail}";
        }

        [$headersBlock, $separator, $body] = $split;
        $newline = str_contains($headersBlock, "\r\n") ? "\r\n" : "\n";
        $lines = preg_split("/\r\n|\n|\r/", $headersBlock) ?: [];

        $rewritten = [];
        $foundFrom = false;
        $skippingFromContinuation = false;

        foreach ($lines as $line) {
            $isContinuation = str_starts_with($line, ' ') || str_starts_with($line, "\t");

            if ($skippingFromContinuation && $isContinuation) {
                continue;
            }
            $skippingFromContinuation = false;

            if (! $isContinuation && str_contains($line, ':')) {
                [$name] = explode(':', $line, 2);
                if (! $foundFrom && strcasecmp(trim($name), 'From') === 0) {
                    $rewritten[] = "From: {$sender}";
                    $foundFrom = true;
                    $skippingFromContinuation = true;
                    continue;
                }
            }

            $rewritten[] = $line;
        }

        if (! $foundFrom) {
            array_unshift($rewritten, "From: {$sender}");
        }

        return implode($newline, $rewritten) . $separator . $body;
    }

    private function normalizeRfc822LineEndings(string $rawEmail): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $rawEmail);

        return str_replace("\n", "\r\n", $normalized);
    }
}
