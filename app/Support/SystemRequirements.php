<?php

namespace App\Support;

use Illuminate\Http\Request;

class SystemRequirements
{
    /**
     * @return array{checks: list<array{id: string, label: string, status: string, message: string}>, has_errors: bool, translations: array<string, string>}
     */
    public function inspect(Request $request): array
    {
        /** @var callable(string, bool, string): array{checks: list<array{id: string, label: string, status: string, message: string}>, has_errors: bool, translations: array<string, string>} $inspect */
        $inspect = require base_path('bootstrap/installer-preflight.php');
        $result = $inspect(base_path(), $request->isSecure(), app()->getLocale());

        /** @var array<string, string> $overrides */
        $overrides = config('installation.requirement_overrides', []);

        foreach ($result['checks'] as &$check) {
            if (isset($overrides[$check['id']])) {
                $check['status'] = $overrides[$check['id']];
                $check['message'] = __('preflight.override', ['status' => $overrides[$check['id']]]);
            }
        }
        unset($check);

        $result['has_errors'] = in_array('error', array_column($result['checks'], 'status'), true);

        return $result;
    }
}
