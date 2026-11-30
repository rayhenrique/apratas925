<?php

namespace App\Models;

use Database\Factories\StoreSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StoreSetting extends Model
{
    /** @use HasFactory<StoreSettingFactory> */
    use HasFactory;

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
        ];
    }
}
