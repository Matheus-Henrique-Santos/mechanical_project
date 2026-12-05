<?php

namespace App\Http\Controllers;

use App\Models\ServiceOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

class ServiceOrderController extends Controller
{
    public function index(): View
    {
        return view('service-orders.index');
    }

    /**
     * Bound through the workshop scope (another workshop's order is a 404); a
     * mechanic opening an order assigned to someone else gets a 404 as well.
     */
    public function show(ServiceOrder $order): View
    {
        Gate::authorize('view-service-order', $order);

        return view('service-orders.show', ['order' => $order]);
    }
}
