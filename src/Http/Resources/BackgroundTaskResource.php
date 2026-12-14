<?php

namespace Comhon\JobTracking\Http\Resources;

use Comhon\JobTracking\Models\BackgroundTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BackgroundTask
 */
class BackgroundTaskResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request)
    {
        return [
            'uuid' => $this->uuid,
            'type' => $this->type,
            'status' => $this->status,
            'result' => $this->result,
            'error' => $this->error,
            'media' => MediaResource::collection($this->whenLoaded('media', fn () => $this->getOfficialMedia())),
            'created_at' => $this->created_at,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'expires_at' => $this->expires_at,
        ];
    }
}
