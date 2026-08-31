<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(Request $request): JsonResponse|View
    {
        $this->authorize('viewAny', Client::class);

        $search = trim((string) $request->query('q', ''));
        $clients = Client::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->limit($request->expectsJson() ? 10 : 100)
            ->get();

        if ($request->expectsJson()) {
            return response()->json($clients);
        }

        return view('clients.index', compact('clients', 'search'));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Client::class);
        $client = Client::create($this->validated($request));

        return response()->json($client, 201);
    }

    public function edit(Client $client): View
    {
        $this->authorize('update', $client);

        return view('clients.edit', compact('client'));
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        $this->authorize('update', $client);
        $client->update($this->validated($request));

        return redirect()->route('clients.edit', $client)->with('success', 'Client details updated successfully.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['individual', 'corporate'])],
            'pin' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'tax_exempt' => ['sometimes', 'boolean'],
        ]);
    }
}
