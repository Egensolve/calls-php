<?php

declare(strict_types=1);

namespace Egensolve\Realtime\Contracts\Calls;

use Egensolve\Realtime\Contracts\Http\ApiResponse;
use Egensolve\Realtime\Contracts\Http\CurlTransport;
use Egensolve\Realtime\Contracts\Http\JsonClient;
use Egensolve\Realtime\Contracts\Http\Transport;

final readonly class CallsClient
{
    private const string SESSIONS = '/api/v1/calls/sessions';

    private const array SOURCES = ['microphone', 'camera', 'screen'];

    private const array GRANTS = [
        'audio:publish', 'video:publish', 'screen:publish', 'tracks:subscribe',
        'participant:remove', 'recording:control',
    ];

    private JsonClient $http;

    public function __construct(string $baseUrl, string $machineCredential, Transport $transport = new CurlTransport(), int $timeoutSeconds = 5)
    {
        $this->http = new JsonClient($baseUrl, $machineCredential, $transport, $timeoutSeconds);
    }

     
    public function createSession(array $request, string $idempotencyKey): ApiResponse
    {
        if (\array_key_exists('version', $request) && $request['version'] !== 1) {
            throw new \InvalidArgumentException('Calls request version must be 1.');
        }

        return $this->http->request('POST', self::SESSIONS, ['version' => 1, ...$request], $idempotencyKey);
    }

    public function session(string $callId): ApiResponse
    {
        return $this->http->request('GET', self::sessionPath($callId));
    }

    public function synchronizeState(string $callId, string $state, string $idempotencyKey): ApiResponse
    {
        if (! \in_array($state, ['connecting', 'active', 'reconnecting'], true)) {
            throw new \InvalidArgumentException('Calls session state is invalid.');
        }

        return $this->http->request('PUT', self::sessionPath($callId).'/state', ['version' => 1, 'state' => $state], $idempotencyKey);
    }

    public function endSession(string $callId, string $idempotencyKey): ApiResponse
    {
        return $this->http->request('DELETE', self::sessionPath($callId), ['version' => 1], $idempotencyKey);
    }

     
    public function createJoinCredential(
        string $callId,
        string $participantRef,
        array $mediaGrants,
        int $expiresInSeconds,
        string $idempotencyKey,
        ?string $admissionRef = null,
    ): ApiResponse {
        self::pathReference($participantRef);
        if (! \array_is_list($mediaGrants) || $expiresInSeconds < 30 || $expiresInSeconds > 300) {
            throw new \InvalidArgumentException('Calls join grants must be a list and expiry must be between 30 and 300 seconds.');
        }
        foreach ($mediaGrants as $grant) {
            if (! \in_array($grant, self::GRANTS, true)) {
                throw new \InvalidArgumentException('Calls media grant is invalid.');
            }
        }
        $payload = [
            'version' => 1,
            'participant_ref' => $participantRef,
            'media_grants' => $mediaGrants,
            'expires_in_seconds' => $expiresInSeconds,
        ];
        if ($admissionRef !== null) {
            $payload['admission_ref'] = self::admissionReference($admissionRef);
        }

        return $this->http->request('POST', self::sessionPath($callId).'/join-credentials', $payload, $idempotencyKey);
    }

    public function removeParticipant(CallAdmissionTarget $target, string $idempotencyKey): ApiResponse
    {
        return $this->http->request('DELETE', self::participantPath($target), self::admissionPayload($target), $idempotencyKey);
    }

    public function readmitParticipant(CallAdmissionTarget $target, string $idempotencyKey): ApiResponse
    {
        return $this->http->request('POST', self::participantPath($target).'/readmit', self::admissionPayload($target), $idempotencyKey);
    }

    public function stopPublication(CallAdmissionTarget $target, string $operationRef, string $source, string $idempotencyKey): ApiResponse
    {
        self::assertSource($source);

        return $this->http->request('POST', self::participantPath($target).'/publication-stops', [
            ...self::admissionPayload($target),
            'operation_ref' => self::operationReference($operationRef),
            'source' => $source,
        ], $idempotencyKey);
    }

     
    public function setPublicationPolicy(
        CallAdmissionTarget $target,
        string $operationRef,
        int $expectedRevision,
        array $restrictedSources,
        string $idempotencyKey,
    ): ApiResponse {
        if ($expectedRevision < 0 || ! \array_is_list($restrictedSources)) {
            throw new \InvalidArgumentException('Calls publication policy revision or sources are invalid.');
        }
        foreach ($restrictedSources as $source) {
            self::assertSource($source);
        }
        if (\count(\array_unique($restrictedSources)) !== \count($restrictedSources)) {
            throw new \InvalidArgumentException('Calls publication policy sources must be unique.');
        }

        return $this->http->request('POST', self::participantPath($target).'/publication-policy', [
            ...self::admissionPayload($target),
            'operation_ref' => self::operationReference($operationRef),
            'expected_revision' => $expectedRevision,
            'restricted_sources' => $restrictedSources,
        ], $idempotencyKey);
    }

    private static function sessionPath(string $callId): string
    {
        return self::SESSIONS.'/'.self::pathReference($callId);
    }

    private static function participantPath(CallAdmissionTarget $target): string
    {
        return self::sessionPath($target->callId).'/participants/'.self::pathReference($target->participantRef);
    }

     
    private static function admissionPayload(CallAdmissionTarget $target): array
    {
        return ['version' => 1, 'admission_ref' => self::admissionReference($target->admissionRef)];
    }

    private static function pathReference(string $reference): string
    {
        if (! \preg_match('/^[!-~]{1,128}$/D', $reference) || \strpbrk($reference, '/\\') !== false
            || $reference === '.' || $reference === '..') {
            throw new \InvalidArgumentException('Calls reference must be bounded path-safe ASCII.');
        }

        return \rawurlencode($reference);
    }

    private static function admissionReference(string $reference): string
    {
        if (! \preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $reference)) {
            throw new \InvalidArgumentException('Calls admission reference must be an uppercase ULID.');
        }

        return $reference;
    }

    private static function operationReference(string $reference): string
    {
        if (! \preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $reference)) {
            throw new \InvalidArgumentException('Calls operation reference is invalid.');
        }

        return $reference;
    }

    private static function assertSource(mixed $source): void
    {
        if (! \in_array($source, self::SOURCES, true)) {
            throw new \InvalidArgumentException('Calls publication source is invalid.');
        }
    }
}
