<?php
declare(strict_types=1);

// -----
// Part of the UPS RESTful (upsoauth) shipping module.
//
// Last updated: v1.5.0
//
// Copyright 2023-2026, Vinos de Frutas Tropicales
//
if (!defined('IS_ADMIN_FLAG') || IS_ADMIN_FLAG !== true) {
    die('Illegal Access');
}

/**
 * This observer class validates an update of the upsoauth.php
 * shipping module's settings, specifically checking that the
 * various handling fees are valid.
 */
class zcObserverUpsOauthAdminObserver
{
    public function __construct()
    {
        global $current_page, $messageStack;

        if ($current_page !== FILENAME_MODULES . '.php' || !isset($_GET['set'], $_GET['module'], $_GET['action'])) {
            return;
        }

        if ($_GET['set'] !== 'shipping' || $_GET['module'] !== 'upsoauth' || $_GET['action'] !== 'save' || !is_array($_POST['configuration'] ?? '')) {
            return;
        }

        $ups_service_code_to_name = [
            '01' => 'Next Day Air',
            '02' => '2nd Day Air',
            '03' => 'Ground',
            '07' => 'Worldwide Express',
            '08' => 'Worldwide Expedited',
            '11' => 'Standard',
            '12' => '3 Day Select',
            '13' => 'Next Day Air Saver',
            '14' => 'Next Day Air Early',
            '54' => 'Worldwide Express Plus',
            '59' => '2nd Day Air A.M.',
            '65' => 'Express Saver',
        ];
        foreach ($_POST['configuration'] as $key => $value) {
            if (!is_string($value)) {
                continue;
            }

            $key = (string)$key;
            if (!str_starts_with($key, 'MODULE_SHIPPING_UPSOAUTH_HANDLING_FEE_')) {
                continue;
            }

            $value = trim($value);
            $original_value = $value;
            $percentage_char = str_ends_with($value, '%') ? '%' : '';
            $value = rtrim($value, '%');
            $minus_sign = str_starts_with($value, '-') ? '-' : '';
            $value = ltrim($value, '-');
            $handling_fee = preg_replace('/[^0-9.]/', '', $value);
            if ($minus_sign . $handling_fee . $percentage_char !== $original_value || !is_numeric($handling_fee)) {
                $service_code = zen_output_string_protected(str_replace('MODULE_SHIPPING_UPSOAUTH_HANDLING_FEE_', '', $key));
                $service_name = $ups_service_code_to_name[$service_code] ?? "unknown code ($service_code)";
                if (!is_numeric($handling_fee)) {
                    $handling_fee = '0';
                    $minus_sign = '';
                    $percentage_char = '';
                }
                $messageStack->add_session(
                    sprintf(MODULE_UPSOAUTH_INVALID_HANDLING_VALUE, zen_output_string_protected($original_value), $service_name, $minus_sign . $handling_fee . $percentage_char)
                );
            }
        }
    }
}
