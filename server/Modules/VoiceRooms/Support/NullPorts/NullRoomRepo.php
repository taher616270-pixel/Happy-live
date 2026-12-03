<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support\NullPorts;

use Modules\VoiceRooms\Repositories\RoomRepoInterface;

/**
 * No voice rooms feature on this server: there is no room to read, and nothing may write one. The base keeps this bound so the
 * application (and `route:list`, which builds every controller) starts without the feature; the feature's provider binds the real
 * repository over it.
 */
final class NullRoomRepo implements RoomRepoInterface
{
    public function all($req)
    {
        return collect();
    }

    public function find($id)
    {
        return null;
    }

    public function findByType($id, $type)
    {
        return null;
    }

    public function create($data)
    {
        throw $this->absent();
    }

    public function update($req, $id)
    {
        throw $this->absent();
    }

    public function save($model)
    {
        throw $this->absent();
    }

    public function delete($id)
    {
        throw $this->absent();
    }

    public function getAllOpening()
    {
        return collect();
    }

    public function getAllOpeningIds()
    {
        return [];
    }

    private function absent(): \RuntimeException
    {
        return new \RuntimeException('The voice rooms feature is not installed.');
    }
}
