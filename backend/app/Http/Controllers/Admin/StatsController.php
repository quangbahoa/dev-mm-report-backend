<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DailyStats;
use Illuminate\Http\Request;

class StatsController extends Controller
{
    public function dashboard(Request $request)
    {
        $date = $request->input('date');

        $query = DailyStats::query();

        if (isset($date[0])) {
            $query->where('time', '>=', strtotime($date[0]));
        }
        if (isset($date[1])) {
            $query->where('time', '<=', strtotime($date[1]));
        }

        $data = $query->selectRaw('
            SUM(new_merchants) AS new_merchants,
            SUM(new_products) AS new_products,
            SUM(new_sku) AS new_sku,
            SUM(visits) AS visits,
            SUM(transactions) AS transactions,
            SUM(orders_total) AS orders_total,
            SUM(orders_success) AS orders_success,
            SUM(orders_failed) AS orders_failed,
            SUM(amount) AS amount
        ')
            ->first();

        $data['sellers_total']  = DailyStats::sum('new_merchants');
        $data['products_total'] = DailyStats::sum('new_products');
        $data['amount']         = '₫' . number_format($data['amount']);

        return api_response($data);
    }
}
