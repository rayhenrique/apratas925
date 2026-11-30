<?php

namespace App\Models;

use Database\Factories\StoreSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StoreSetting extends Model
{
    /** @use HasFactory<StoreSettingFactory> */
    use HasFactory;

    public const AUDIENCE_MODES = ['off', 'basic', 'estimated'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'whatsapp_number',
        'free_shipping_label',
        'business_details',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'singleton_key' => 1,
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'singleton_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'whatsapp_number' => 'string',
            'free_shipping_label' => 'string',
            'business_details' => 'array',
            'audience_mode' => 'string',
            'audience_approved_at' => 'datetime',
        ];
    }

    public function audienceMode(): string
    {
        return $this->audience_approved_at !== null && in_array($this->audience_mode, self::AUDIENCE_MODES, true)
            ? $this->audience_mode
            : 'off';
    }
}
