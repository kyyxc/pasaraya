<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class BuyerAddressController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('User/Addresses', [
            'addresses' => Address::query()
                ->where('user_id', $request->user()->id)
                ->orderByDesc('is_default')
                ->latest()
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->rules());
        $userId = $request->user()->id;

        DB::transaction(function () use ($validated, $userId): void {
            User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $hasAddresses = Address::query()->where('user_id', $userId)->exists();
            $makeDefault = (bool) ($validated['is_default'] ?? false) || ! $hasAddresses;

            if ($makeDefault) {
                Address::query()->where('user_id', $userId)->update(['is_default' => false]);
            }

            Address::query()->create([
                ...collect($validated)->except('is_default')->all(),
                'user_id' => $userId,
                'is_default' => $makeDefault,
            ]);
        });

        return back()->with('success', 'Alamat berhasil disimpan.');
    }

    public function update(Request $request, Address $address): RedirectResponse
    {
        $address = $this->ownedAddress($request, $address);
        $validated = $request->validate($this->rules());

        DB::transaction(function () use ($address, $validated): void {
            User::query()->whereKey($address->user_id)->lockForUpdate()->firstOrFail();
            $locked = Address::query()->where('user_id', $address->user_id)->lockForUpdate()->findOrFail($address->id);
            $makeDefault = (bool) ($validated['is_default'] ?? false) || $locked->is_default;

            if ($makeDefault) {
                Address::query()->where('user_id', $locked->user_id)->whereKeyNot($locked->id)->update(['is_default' => false]);
            }

            $locked->fill(collect($validated)->except('is_default')->all());
            $locked->is_default = $makeDefault;
            $locked->save();
        });

        return back()->with('success', 'Alamat berhasil diperbarui.');
    }

    public function destroy(Request $request, Address $address): RedirectResponse
    {
        $address = $this->ownedAddress($request, $address);

        DB::transaction(function () use ($address): void {
            User::query()->whereKey($address->user_id)->lockForUpdate()->firstOrFail();
            $locked = Address::query()->where('user_id', $address->user_id)->lockForUpdate()->findOrFail($address->id);
            $wasDefault = $locked->is_default;
            $locked->delete();

            if ($wasDefault) {
                $replacement = Address::query()->where('user_id', $address->user_id)->oldest('id')->first();
                $replacement?->update(['is_default' => true]);
            }
        });

        return back()->with('success', 'Alamat berhasil dihapus.');
    }

    public function setDefault(Request $request, Address $address): RedirectResponse
    {
        $address = $this->ownedAddress($request, $address);

        DB::transaction(function () use ($address): void {
            User::query()->whereKey($address->user_id)->lockForUpdate()->firstOrFail();
            $locked = Address::query()->where('user_id', $address->user_id)->lockForUpdate()->findOrFail($address->id);
            Address::query()->where('user_id', $address->user_id)->whereKeyNot($locked->id)->update(['is_default' => false]);
            $locked->update(['is_default' => true]);
        });

        return back()->with('success', 'Alamat utama berhasil diubah.');
    }

    /** @return array<string, array<int, string>> */
    private function rules(): array
    {
        return [
            'label' => ['nullable', 'string', 'max:50'],
            'recipient_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'regex:/^[0-9+() .-]{7,20}$/'],
            'address_line' => ['required', 'string', 'max:1000'],
            'district' => ['nullable', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    private function ownedAddress(Request $request, Address $address): Address
    {
        $owned = Address::query()
            ->where('user_id', $request->user()->id)
            ->find($address->id);

        abort_unless($owned, 404);

        return $owned;
    }
}
