<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Traits\functions;

class planController extends Controller{
    use functions;

    // Planes visibles en la landing
    public function index(){
        $plans = Plan::query()
            ->where('is_active', true)
            ->where('is_public', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Plan $plan) => $plan->toPublicArray());

        return response()->json($plans);
    }
}
