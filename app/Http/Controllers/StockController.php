<?php

namespace App\Http\Controllers;

use App\Models\Intervention;
use App\Models\InventoryItem;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Available Stocks (group, Dec 3): how much of each program's goods is left, DA's and LGU's apart. DA sees its own
 * programs, LGU its own, OMAG both, before sending a request to the office that has it. Read only: OMAG records the
 * deliveries and releases under Inventory.
 */
class StockController extends Controller
{
    public function index(Request $request): View
    {
        $sources = match ($request->user()->office()) {
            Role::OFFICE_DA => [Intervention::SOURCE_DA],
            Role::OFFICE_LGU => [Intervention::SOURCE_LGU],
            default => Intervention::SOURCES,
        };
        $items = InventoryItem::withStock()->get()->keyBy('id');

        $programs = Intervention::active()->whereIn('source', $sources)->orderBy('name')->get()
            ->map(function (Intervention $program) use ($items) {
                $item = $items->get($program->inventory_item_id);

                return [
                    'program' => $program,
                    'item' => $item,
                    'balance' => $item?->balance(),
                    'low' => $item?->isLow() ?? false,
                ];
            })
            ->groupBy(fn (array $row) => $row['program']->source);

        return view('stocks.index', ['sources' => $sources, 'programs' => $programs]);
    }
}
