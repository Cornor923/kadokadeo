<?php

namespace App\Http\Resources;

use App\Services\SkinService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// a player named on a page (resources/js/components/UserName.vue): select `skin` too when the columns are chosen
class UserLightResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'etwin_id' => $this->etwin_id,
            'display_name' => $this->display_name,
            // the skin of his name (config kado.skins), null for none
            'skin' => app(SkinService::class)->shown($this->resource->skin),
        ];
    }
}
