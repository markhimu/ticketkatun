<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Customer;
use Illuminate\Http\Request;

abstract class Controller
{
    /** The signed-in customer. Routes already require `account:customer`; this is a second, typed check. */
    protected function customer(Request $request): Customer
    {
        $a = $request->user();

        return $a instanceof Customer ? $a : throw ApiException::forbidden();
    }

    /** The signed-in platform admin (`account:admin` routes). */
    protected function admin(Request $request): Admin
    {
        $a = $request->user();

        return $a instanceof Admin ? $a : throw ApiException::forbidden();
    }
}
