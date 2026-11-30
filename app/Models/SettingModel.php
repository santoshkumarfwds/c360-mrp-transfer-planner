<?php

namespace App\Models;

use CodeIgniter\Model;

class SettingModel extends Model
{
    protected $table         = 'settings';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['key', 'value', 'description'];
    protected $useTimestamps = true;
    protected $createdField  = '';

    private ?array $cache = null;

    public function getValue(string $key, ?string $default = null): ?string
    {
        $this->cache ??= array_column($this->findAll(), 'value', 'key');

        return $this->cache[$key] ?? $default;
    }

    public function setValue(string $key, string $value): void
    {
        $this->builder()->where('key', $key)->update(['value' => $value, 'updated_at' => date('Y-m-d H:i:s')]);
        $this->cache = null;
    }
}
