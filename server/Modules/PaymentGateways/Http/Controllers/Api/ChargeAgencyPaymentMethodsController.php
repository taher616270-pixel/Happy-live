<?php

namespace Modules\PaymentGateways\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateways\Entities\ChargeAgencyPaymentMethod;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Http\Resources\ChargeAgencyPaymentMethodResource;

/**
 * The charging agent's own payment methods (owner 2026-11-16): a free name and a picture he uploads, in the order he sets. Whose they are is never
 * read from the request: the agency is the one the signed-in user owns, and a method id that is not that agency's answers "not found" (the same
 * answer an id that does not exist gives), so one agent can neither read nor change another's.
 */
class ChargeAgencyPaymentMethodsController extends Controller
{
    public const MAX_METHODS = 20;

    private const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public function index(Request $request)
    {
        $agency = $this->ownAgency($request);

        return Common::apiResponse(1, '', ChargeAgencyPaymentMethodResource::collection($this->methods($agency)));
    }

    public function store(Request $request)
    {
        $agency = $this->ownAgency($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'image' => ['required', 'file', 'image', 'max:3072'],
        ]);

        $method = DB::transaction(function () use ($agency, $data, $request) {
            // the agency row is the lock the count and the new place are read under: two presses at once cannot pass the limit together
            ShippingAgency::query()->whereKey($agency->id)->lockForUpdate()->first();
            if (ChargeAgencyPaymentMethod::where('agency_id', $agency->id)->count() >= self::MAX_METHODS) {
                abort(422, __('paymentgateways::api_responses.payment_methods_limit'));
            }

            return ChargeAgencyPaymentMethod::create([
                'agency_id' => $agency->id,
                'name' => trim($data['name']),
                'image' => Common::upload('agency_payment_methods', $request->file('image'), null, self::IMAGE_MIMES, 3),
                'sort' => (int) ChargeAgencyPaymentMethod::where('agency_id', $agency->id)->max('sort') + 1,
            ]);
        });

        return Common::apiResponse(1, '', new ChargeAgencyPaymentMethodResource($method));
    }

    public function update(Request $request, int $id)
    {
        $agency = $this->ownAgency($request);
        $method = $this->ownMethod($agency, $id);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'filled', 'max:80'],
            'image' => ['sometimes', 'file', 'image', 'max:3072'],
        ]);

        $old = $method->image;
        if (isset($data['name'])) {
            $method->name = trim($data['name']);
        }
        if ($request->hasFile('image')) {
            $method->image = Common::upload('agency_payment_methods', $request->file('image'), null, self::IMAGE_MIMES, 3);
        }
        $method->save();
        if ($old !== $method->image) {
            $this->forget($old);
        }

        return Common::apiResponse(1, '', new ChargeAgencyPaymentMethodResource($method));
    }

    public function destroy(Request $request, int $id)
    {
        $agency = $this->ownAgency($request);
        $method = $this->ownMethod($agency, $id);
        $image = $method->image;
        $method->delete();
        $this->forget($image);

        return Common::apiResponse(1, '', ChargeAgencyPaymentMethodResource::collection($this->methods($agency)));
    }

    /** the new order: ids[] is the agent's methods in the order he wants; an id that is not his is refused and nothing moves */
    public function reorder(Request $request)
    {
        $agency = $this->ownAgency($request);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:' . self::MAX_METHODS], 'ids.*' => ['integer', 'distinct']]);

        $own = ChargeAgencyPaymentMethod::where('agency_id', $agency->id)->pluck('id')->all();
        if (array_diff($data['ids'], $own) !== []) {
            return Common::apiResponse(0, __('paymentgateways::api_responses.payment_method_not_found'), null, 404);
        }

        DB::transaction(function () use ($agency, $data) {
            foreach (array_values($data['ids']) as $place => $id) {
                ChargeAgencyPaymentMethod::where('agency_id', $agency->id)->whereKey($id)->update(['sort' => $place + 1]);
            }
        });

        return Common::apiResponse(1, '', ChargeAgencyPaymentMethodResource::collection($this->methods($agency)));
    }

    private function ownAgency(Request $request): ShippingAgency
    {
        $userId = (int) ($request->user()->id ?? 0);
        $agency = $userId > 0 ? ShippingAgency::query()->where('app_owner_id', $userId)->first() : null;
        abort_if($agency === null, 404, __('paymentgateways::api_responses.agency'));

        return $agency;
    }

    private function ownMethod(ShippingAgency $agency, int $id): ChargeAgencyPaymentMethod
    {
        $method = ChargeAgencyPaymentMethod::where('agency_id', $agency->id)->whereKey($id)->first();
        abort_if($method === null, 404, __('paymentgateways::api_responses.payment_method_not_found'));

        return $method;
    }

    private function methods(ShippingAgency $agency)
    {
        return ChargeAgencyPaymentMethod::where('agency_id', $agency->id)->orderBy('sort')->orderBy('id')->get();
    }

    private function forget(?string $path): void
    {
        if ($path !== null && $path !== '' && ! str_contains($path, '..')) {
            Storage::disk(Common::webDisk())->delete($path);
        }
    }
}
