<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M2 Spec §1/§4. No client-level branch scoping (Policy Spec §7) — any
 * branch can quote to any client, so index() isn't filtered by branch_id.
 *
 * JSON throughout: this backs the search-as-you-type + inline-creation
 * Livewire component (App\Livewire\ClientPicker), not a standalone
 * client-management page — the M2 spec describes clients as something
 * staff create in the moment of quoting, not managed separately.
 */
class ClientController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Client::class);

        $search = trim((string) $request->query('q', ''));

        $clients = Client::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->limit(10)
            ->get();

        return response()->json($clients);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Client::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['individual', 'corporate'])],
            'pin' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'tax_exempt' => ['sometimes', 'boolean'],
        ]);

        $client = Client::create($validated);

        return response()->json($client, 201);
    }
}
