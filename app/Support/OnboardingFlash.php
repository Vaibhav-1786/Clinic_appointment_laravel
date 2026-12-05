<?php

namespace App\Support;

/** Builds the non-secret flash payload shown to the admin after a doctor approval. */
final class OnboardingFlash
{
    /** Public IDs only. */
    public static function ids(array $credentials): array
    {
        return collect($credentials)->only(['doctor_code', 'clinic_code', 'clinic_name'])->all();
    }

    /** @param array{credentials: array<string,mixed>, onboarding_email: \ArrayObject} $result */
    public static function message(array $result): string
    {
        $email = (string) ($result['credentials']['email'] ?? '');
        if (($result['onboarding_email']['status'] ?? '') !== 'sent') {
            return __('onboarding.failed_note', ['email' => $email]);
        }

        return __(($result['credentials']['new_account'] ?? true) ? 'onboarding.sent_note' : 'onboarding.existing_note', ['email' => $email]);
    }
}
