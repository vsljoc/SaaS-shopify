<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

/**
 * A message a visitor sent through one of the site's forms, in the tenant schema
 * (design/notes/LEADS.md).
 *
 * @property int $id
 * @property string $kind contact, signup, enquiry or form (a custom form)
 * @property ?int $page_id
 * @property string $section_id
 * @property string $form_title
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property ?string $message
 * @property array<string, string> $fields
 * @property string $source_url
 * @property ?string $attachment  a picture the visitor attached, on the site's private disk
 * @property string $status new, read or archived
 * @property ?\Illuminate\Support\Carbon $read_at
 * @property \Illuminate\Support\Carbon $created_at
 */
class SiteLead extends Model
{
    public const KINDS = ['contact', 'signup', 'enquiry', 'form'];
    public const STATUSES = ['new', 'read', 'archived'];

    protected $connection = 'tenant';
    protected $table = 'site_leads';

    /** Same as the PostgreSQL grammar's format; pinned so dates still cast after tenancy ends. */
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $fillable = [
        'kind', 'page_id', 'section_id', 'form_title', 'name', 'email', 'phone', 'message', 'fields',
        'source_url', 'status', 'ip_hash', 'read_at', 'attachment',
    ];

    protected $attributes = [
        'status' => 'new',
        'fields' => '{}',
    ];

    protected $hidden = ['ip_hash'];

    protected function casts(): array
    {
        return [
            'page_id' => 'integer',
            'fields' => 'json:unicode',
            'read_at' => 'datetime',
        ];
    }

    /** Who it is from; a custom form need not ask. */
    public function who(): string
    {
        return $this->name ?: ($this->email ?: ($this->phone ?: 'A visitor'));
    }

    public static function kindLabel(string $kind): string
    {
        return match ($kind) {
            'signup' => 'Sign-up',
            'enquiry' => 'Enquiry',
            'form' => 'Custom form',
            default => 'Contact',
        };
    }
}
