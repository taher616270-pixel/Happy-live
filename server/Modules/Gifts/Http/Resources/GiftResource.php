<?php

namespace Modules\Gifts\Http\Resources;
use App\Helpers\StorageHelper;

use App\Support\FeatureCalls;
use Illuminate\Http\Resources\Json\JsonResource;

class GiftResource extends JsonResource
{
    /**
     * Whether the user looking at the list may send a gift that asks for vip level N. The same condition the send checks
     * (GiftPayment::assertVipAllowed): an ACTIVE vip of the vip centre at that level or above, not what the user spent. A gift that asks
     * for no level is open to everyone. The old call read the level of `$this->receiver`, an attribute a gift never has, so every vip gift
     * stayed locked (#1290). Asked once per required level per request, not once per gift of the list.
     */
    private function viewerHoldsVip($request, int $level): bool
    {
        if ($level <= 0) {
            return true;
        }
        $userId = $request->user()?->id;
        if ($userId === null) {
            return false;
        }
        $answers = $request->attributes->get('gift_viewer_vip_holds', []);
        $key = $userId . ':' . $level;
        if (! array_key_exists($key, $answers)) {
            $answers[$key] = (bool) FeatureCalls::call('vip.holds_level', false, $userId, $level);
            $request->attributes->set('gift_viewer_vip_holds', $answers);
        }

        return $answers[$key];
    }

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
//        $userId = request('user_id') ?? request()->user()->id;
//        $hasPivotType11 = $request->query('type') == 11 && isset($this->pivot);
        return [
            'id' => $this->id,
            'name' =>  $this->name,
            // 'type' => $this->type = 1 ? 'normal' : 'hot',
            'type' => $this->category?->type ?? 'normal',
            'price' => $this->price ?: 0,
            'img' => $this->img ?: '',
            'show_img' => $this->show_img ?: '',
            'show_img2' => $this->show_img2 ?: '',
            'vip_level' => $this->vip_level ?: 0,
            'badges' => $request->attributes->get('gift_badges', [])[(int) $this->id] ?? [],
            'is_on' => $this->viewerHoldsVip($request, (int) $this->vip_level) ? 1 : 0,
            'music_gift' => $this->music_gift ? 1 : 0,
            'image_type' => $this->image_type ?? '',
            'quantity' => $this->when(
                isset($this->pivot->quantity),
                function () {
                    return $this->pivot->quantity;
                }
            ),

            'expire' => $this->when(
                isset($this->pivot->expire),
                function () {
                    return $this->pivot->expire;
                }
            ),
        ];
    }
}
