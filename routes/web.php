<?php

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Route;

Route::bind('evalId', function ($value) {
    try {
        if (ctype_xdigit($value) && strlen($value) > 20) {
            return Crypt::decryptString(hex2bin($value));
        }

        return $value;
    } catch (Exception $e) {
        abort(404);
    }
});

require __DIR__.'/web/auth.php';
require __DIR__.'/web/admin.php';
require __DIR__.'/web/cobit.php';
require __DIR__.'/web/cobit_role.php';
require __DIR__.'/web/design_factor.php';
require __DIR__.'/web/assessment.php';
require __DIR__.'/web/spreadsheet.php';
