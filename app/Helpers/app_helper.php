<?php

use CodeIgniter\I18n\Time;

if (! function_exists('setting')) {
    /**
     * Read a typed setting value from system_settings.
     */
    function setting(string $key, mixed $default = null): mixed
    {
        $row = db_connect()->table('system_settings')
            ->select('value, value_type')
            ->where('setting_key', $key)
            ->get()
            ->getRowArray();

        if ($row === null) {
            return $default;
        }

        return match ($row['value_type']) {
            'int', 'integer' => (int) $row['value'],
            'float', 'decimal' => (float) $row['value'],
            'bool', 'boolean' => filter_var($row['value'], FILTER_VALIDATE_BOOL),
            default => $row['value'],
        };
    }
}

if (! function_exists('now_wib')) {
    function now_wib(): Time
    {
        return Time::now('Asia/Jakarta');
    }
}
