<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Contracts\View\View;

class CustomerController extends Controller
{
    public function index(): View
    {
        return view('customers.index');
    }

    /**
     * Bound through the workshop scope: another workshop's customer is a 404.
     */
    public function show(Customer $customer): View
    {
        return view('customers.show', ['customer' => $customer]);
    }
}
