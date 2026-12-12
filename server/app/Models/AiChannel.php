<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class AiChannel extends Model
{
    protected $table = 'v2_ai_channel';
    protected $guarded = ['id'];
    protected $casts = [
        'enabled' => 'boolean',
        'is_default' => 'boolean',
        'key_configured' => 'boolean',
        'sort' => 'integer',
    ];

    /** 明文密钥只进加密字段，绝不落库明文 */
    public function setPlainKey(?string $plain): void
    {
        if ($plain === null || $plain === '') {
            $this->key_encrypted = null;
            $this->key_configured = false;
            return;
        }
        $this->key_encrypted = Crypt::encryptString($plain);
        $this->key_configured = true;
    }

    /** 解密失败返回 null，不抛错到接口 */
    public function plainKey(): ?string
    {
        if (empty($this->key_encrypted)) {
            return null;
        }
        try {
            return Crypt::decryptString($this->key_encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    /** 备用密钥池上限（主密钥之外） */
    public const MAX_BACKUP_KEYS = 5;

    /** 备用密钥只进加密字段，存 Crypt 加密后的 JSON 数组，绝不落库明文 */
    public function setPlainBackupKeys(array $plains): void
    {
        $plains = array_values(array_filter(array_map(
            fn ($v) => is_string($v) ? trim($v) : '',
            $plains
        )));
        $plains = array_slice($plains, 0, self::MAX_BACKUP_KEYS);
        if ($plains === []) {
            $this->backup_keys_encrypted = null;
            return;
        }
        $this->backup_keys_encrypted = Crypt::encryptString(json_encode($plains));
    }

    /** 解密失败返回空数组，不抛错到接口；永不经接口回显 */
    public function plainBackupKeys(): array
    {
        if (empty($this->backup_keys_encrypted)) {
            return [];
        }
        try {
            $decoded = json_decode(Crypt::decryptString($this->backup_keys_encrypted), true);
        } catch (\Throwable) {
            return [];
        }
        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    /** 按故障转移顺序返回全部可用密钥：主密钥在前，备用密钥按序在后 */
    public function plainKeysInOrder(): array
    {
        $keys = $this->plainBackupKeys();
        $primary = $this->plainKey();
        if ($primary !== null && $primary !== '') {
            array_unshift($keys, $primary);
        }
        return array_values(array_unique($keys));
    }

    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'provider' => $this->provider,
            'base_url' => $this->base_url,
            // 只返回是否已配置，绝不返回密钥明文或密文
            'key_configured' => (bool) $this->key_configured,
            // 备用密钥只返回把数
            'backup_keys_count' => count($this->plainBackupKeys()),
            'enabled' => (bool) $this->enabled,
            'is_default' => (bool) $this->is_default,
            'sort' => $this->sort,
            'created_at' => $this->created_at?->timestamp,
            'updated_at' => $this->updated_at?->timestamp,
        ];
    }
}
