<?php

namespace App\Http\Resources;

use App\Services\SkinService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AchievementLevelResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'level' => $this->level,
            'target' => $this->target,
            'reward' => $this->reward,
            // (null when the skins are off, or once it is withdrawn from the catalogue)
            'skin' => app(SkinService::class)->shown($this->resource->skin),
            'icon' => $this->icon,
        ];
    }
}
