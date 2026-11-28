<?php

declare(strict_types=1);

namespace Egensolve\Realtime\Contracts\Calls;

final readonly class CallAdmissionTarget
{
    public function __construct(
        public string $callId,
        public string $participantRef,
        public string $admissionRef,
    ) {
    }
}
