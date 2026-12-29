<?php

namespace App\Models;

use App\Support\PublicAssetHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BapNumber extends Model
{
    use SoftDeletes;

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_SELESAI = 'SELESAI';

    public const SO_RESULT_TYPES = [
        'NBH',
        'NBL',
        'KOREKSI',
        'WRITE OFF',
        'SELISIH',
        'KESESUAIAN',
        'FRAUD',
        'DENDA',
        'NBH CASHBACK',
        'LAINNYA',
    ];

    private const INDONESIAN_MONTHS_UPPER = [
        1  => 'JANUARI',
        2  => 'FEBRUARI',
        3  => 'MARET',
        4  => 'APRIL',
        5  => 'MEI',
        6  => 'JUNI',
        7  => 'JULI',
        8  => 'AGUSTUS',
        9  => 'SEPTEMBER',
        10 => 'OKTOBER',
        11 => 'NOVEMBER',
        12 => 'DESEMBER',
    ];

    protected $fillable = [
        'bap_id',
        'audit_document_id',
        'bap_date',
        'business_entities',
        'primary_business_entity',
        'bank_burden_entity',
        'salary_burden_entity',
        'bap_number',
        'formatted_bap_number',
        'pic',
        'store_code',
        'location_name',
        'purpose',
        'refnote',
        'receipt_proof',
        'write_off_note',
        'so_result_types',
        'nominal',
        'nbl_amount',
        'nbh_additional_amount',
        'status',
        'is_checked',
        'checked_at',
        'checked_by',
        'attachment_path',
        'attachment_name',
        'instruction',
        'hrd_pic',
        'period_label',
        'created_by',
    ];

    protected $casts = [
        'bap_date'              => 'date:Y-m-d',
        'business_entities'     => 'array',
        'bap_number'            => 'integer',
        'so_result_types'       => 'array',
        'nominal'               => 'decimal:2',
        'nbl_amount'            => 'decimal:2',
        'nbh_additional_amount' => 'decimal:2',
        'is_checked'            => 'boolean',
        'checked_at'            => 'datetime',
    ];

    public function bap(): BelongsTo
    {
        return $this->belongsTo(Bap::class, 'bap_id');
    }

    public function auditDocument(): BelongsTo
    {
        return $this->belongsTo(AuditDocument::class, 'audit_document_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checkedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function nbhItems(): HasMany
    {
        return $this->hasMany(BapNumberNbhItem::class, 'bap_number_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function revisionNotes(): HasMany
    {
        return $this->hasMany(BapRevisionNote::class, 'bap_number_id')
            ->orderByDesc('id');
    }

    public function attachmentUrl(): ?string
    {
        return PublicAssetHelper::url($this->attachment_path);
    }

    public function effectiveAttachmentUrl(): ?string
    {
        if ($this->attachment_path) {
            return $this->attachmentUrl();
        }

        if ($this->bap_id) {
            return route('bap.show', $this->bap_id);
        }

        if ($this->audit_document_id && $this->auditDocument) {
            return $this->auditDocument->file_url ?: (\Illuminate\Support\Facades\Storage::url($this->auditDocument->file_path) ?: null);
        }

        return null;
    }

    public function effectivePdfUrl(): ?string
    {
        if ($this->bap_id) {
            return route('bap.export-pdf', $this->bap_id);
        }

        if ($this->attachment_path || ($this->audit_document_id && $this->auditDocument)) {
            return $this->effectiveAttachmentUrl();
        }

        return null;
    }

    public function effectiveAttachmentLabel(): ?string
    {
        if ($this->attachment_name) {
            return $this->attachment_name;
        }

        if ($this->bap_id) {
            return 'BAP ' . $this->formatted_bap_number;
        }

        if ($this->audit_document_id && $this->auditDocument) {
            return $this->auditDocument->file_name ?: $this->auditDocument->title;
        }

        return null;
    }

    public function resolvedBankEntity(): string
    {
        return trim((string) ($this->bank_burden_entity ?: $this->primary_business_entity ?: '')) ?: 'LAINNYA';
    }

    public function resolvedSalaryEntity(): string
    {
        return trim((string) ($this->salary_burden_entity ?: $this->resolvedBankEntity())) ?: 'LAINNYA';
    }

    public function resolvedLocationLabel(): string
    {
        return trim((string) ($this->location_name ?: $this->store_code ?: '-'));
    }

    public function statusLabel(): string
    {
        return $this->status === self::STATUS_SELESAI ? 'Selesai' : 'Pending';
    }

    public static function indonesianMonthUpper(?Carbon $date): string
    {
        if (!$date) {
            return '';
        }

        return self::INDONESIAN_MONTHS_UPPER[(int) $date->format('n')] ?? strtoupper($date->format('F'));
    }

    public static function nextNumberForEntity(string $primaryEntity, int $year): int
    {
        $max = (int) static::withTrashed()
            ->where('primary_business_entity', $primaryEntity)
            ->whereYear('bap_date', $year)
            ->max('bap_number');

        return $max + 1;
    }

    public static function formatNumberString(int $sequence, string $letterCode, Carbon $date): string
    {
        return Bap::formatNumber($sequence, $letterCode, $date);
    }

    /**
     * Sinkronisasi otomatis dokumen BAP ke register Nomor BAP Audit + draft rincian tim NBH.
     */
    public static function syncFromBap(Bap $bap): self
    {
        $bap->loadMissing(['businessEntity', 'store']);

        $resolvedEntity = trim((string) (
            $bap->businessEntity?->name
            ?? $bap->custom_entity_name
            ?? $bap->store?->business_entity
            ?? ''
        )) ?: 'LAINNYA';

        $date = $bap->bap_date ? Carbon::parse($bap->bap_date) : now();
        $sequence = (int) ($bap->sequence ?: 1);
        $totalLoss = (float) ($bap->total_loss ?? 0);
        $soTypes = static::resolveSoTypesFromBap($bap);

        $storeCode = $bap->store?->code ? strtoupper(trim($bap->store->code)) : null;
        $locationName = trim((string) ($bap->store?->name ?: $bap->location_label ?: '')) ?: null;

        $record = static::withTrashed()->where('bap_id', $bap->id)->first();
        if (!$record) {
            $record = static::whereNull('bap_id')
                ->where('formatted_bap_number', $bap->number)
                ->first();
        }

        if ($record) {
            if ($record->trashed()) {
                $record->restore();
            }

            $record->fill([
                'bap_id'                  => $bap->id,
                'bap_date'                => $date->format('Y-m-d'),
                'primary_business_entity' => $resolvedEntity,
                'bap_number'              => $sequence,
                'formatted_bap_number'    => $bap->number,
                'pic'                     => trim((string) $bap->auditor_name) ?: '-',
                'store_code'              => $storeCode ?: $record->store_code,
                'location_name'           => $locationName ?: $record->location_name,
                'purpose'                 => trim((string) $bap->subject) ?: '-',
                'nominal'                 => $totalLoss,
            ]);

            if (empty($record->business_entities)) {
                $record->business_entities = [$resolvedEntity];
            }
            if (empty($record->bank_burden_entity)) {
                $record->bank_burden_entity = $resolvedEntity;
            }
            if (empty($record->salary_burden_entity)) {
                $record->salary_burden_entity = $record->bank_burden_entity ?: $resolvedEntity;
            }
            if (empty($record->so_result_types)) {
                $record->so_result_types = $soTypes;
            }
            if (empty($record->period_label)) {
                $record->period_label = static::indonesianMonthUpper($date);
            }

            $record->save();
        } else {
            $record = static::create([
                'bap_id'                  => $bap->id,
                'bap_date'                => $date->format('Y-m-d'),
                'business_entities'       => [$resolvedEntity],
                'primary_business_entity' => $resolvedEntity,
                'bank_burden_entity'      => $resolvedEntity,
                'salary_burden_entity'    => $resolvedEntity,
                'bap_number'              => $sequence,
                'formatted_bap_number'    => $bap->number,
                'pic'                     => trim((string) $bap->auditor_name) ?: '-',
                'store_code'              => $storeCode,
                'location_name'           => $locationName,
                'purpose'                 => trim((string) $bap->subject) ?: '-',
                'so_result_types'         => $soTypes,
                'nominal'                 => $totalLoss,
                'nbl_amount'              => 0,
                'nbh_additional_amount'   => 0,
                'status'                  => self::STATUS_PENDING,
                'is_checked'              => false,
                'period_label'            => static::indonesianMonthUpper($date),
                'created_by'              => $bap->created_by,
            ]);
        }

        // Seed draft team split from BAP responsibles only if checker has not added items yet
        if ($record->nbhItems()->count() === 0 && is_array($bap->responsibles) && count($bap->responsibles) > 0) {
            foreach (array_values($bap->responsibles) as $idx => $person) {
                if (!is_array($person)) {
                    continue;
                }
                $name = trim((string) ($person['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $pct = isset($person['percentage']) ? (float) $person['percentage'] : null;
                $amount = isset($person['amount'])
                    ? (float) $person['amount']
                    : ($pct !== null ? round(($totalLoss * $pct) / 100, 2) : 0);

                $record->nbhItems()->create([
                    'sort_order'    => $idx,
                    'employee_name' => $name,
                    'position'      => filled($person['position'] ?? null) ? trim((string) $person['position']) : null,
                    'percentage'    => $pct,
                    'amount'        => $amount,
                ]);
            }
        }

        return $record->fresh(['nbhItems']);
    }

    /**
     * Sinkronisasi otomatis dokumen BAP yang diunggah ke audit (audit_documents.document_type = 'BAP').
     */
    public static function syncFromAuditDocument(AuditDocument $doc): ?self
    {
        if ($doc->document_type !== 'BAP') {
            return null;
        }

        $doc->loadMissing(['audit.store', 'audit.auditor', 'audit.findings', 'uploader']);
        $audit = $doc->audit;
        if (!$audit) {
            return null;
        }

        $combinedText = strtoupper(trim(($doc->title ?? '') . ' ' . ($doc->file_name ?? '') . ' ' . ($audit->audit_number ?? '')));
        $resolvedEntity = static::detectEntityFromDocument($doc, $audit);

        $date = static::detectDateFromDocument($doc, $audit);

        $entityModel = BusinessEntity::where('name', $resolvedEntity)->first();
        $letterCode = $entityModel ? $entityModel->letterCode() : 'IA';

        $auditNumberTrimmed = trim((string) ($audit->audit_number ?? ''));
        $auditBapDocsCount = $audit->documents()->where('document_type', 'BAP')->count();
        $auditNumberMatchesEntity = static::auditNumberMatchesEntityCode($auditNumberTrimmed, $letterCode);

        $seq = static::detectSequenceFromDocument($doc, $audit, $resolvedEntity, $date, $auditNumberMatchesEntity);

        if ($auditBapDocsCount <= 1 && $auditNumberMatchesEntity && preg_match('#/INTERNAL\s*AUDIT/#i', $auditNumberTrimmed)) {
            $formattedNumber = $auditNumberTrimmed;
        } else {
            $formattedNumber = static::formatNumberString($seq, $letterCode, $date);
        }

        $storeCode = $audit->store?->code ? mb_substr(strtoupper(trim((string) $audit->store->code)), 0, 255) : null;
        $locationName = trim((string) ($audit->store?->name ?: $audit->location ?: '')) ?: null;
        $pic = trim((string) ($audit->auditor?->name ?: $doc->uploader?->name ?: '-'));
        $purpose = trim((string) ($doc->title ?: $audit->title ?: $doc->file_name ?: '-'));

        $nominal = 0.0;
        $nbl = 0.0;
        $soTypes = ['NBH'];

        if (str_contains($combinedText, 'KESESUAIAN') || str_contains(strtoupper((string) ($doc->notes ?? '')), 'KESESUAIAN')) {
            $soTypes = ['KESESUAIAN'];
        } elseif ($auditBapDocsCount <= 1 && $audit->findings->isNotEmpty()) {
            $nominal = (float) $audit->findings->sum('loss_amount');
            $nbl = (float) $audit->findings->sum('surplus_amount');
            if ($nominal <= 0 && $nbl > 0) {
                $soTypes = ['NBL'];
            } elseif ($nominal <= 0 && $audit->findings->every(fn ($f) => $f->severity === Finding::SEVERITY_KESESUAIAN)) {
                $soTypes = ['KESESUAIAN'];
            }
        }

        if ($nominal <= 0 && filled($doc->notes) && preg_match('/NBH\s*RP\.?\s*([0-9.,]+)/i', (string) $doc->notes, $m)) {
            $raw = str_replace('.', '', $m[1]);
            $raw = str_replace(',', '.', $raw);
            if (is_numeric($raw)) {
                $nominal = (float) $raw;
            }
        }

        $record = static::withTrashed()->where('audit_document_id', $doc->id)->first();
        if (!$record && $formattedNumber !== '') {
            $record = static::whereNull('bap_id')
                ->whereNull('audit_document_id')
                ->where('formatted_bap_number', $formattedNumber)
                ->first();
        }
        if (!$record) {
            // Link cleanly to an existing unlinked manual row if entity + number match
            $record = static::whereNull('bap_id')
                ->whereNull('audit_document_id')
                ->where('primary_business_entity', $resolvedEntity)
                ->where('bap_number', $seq)
                ->whereYear('bap_date', $date->year)
                ->first();
        }

        if ($record) {
            if ($record->trashed()) {
                $record->restore();
            }

            $record->fill([
                'audit_document_id' => $doc->id,
                'location_name'     => $record->location_name ?: $locationName,
            ]);

            if ($nominal > 0 && (float) $record->nominal <= 0) {
                $record->nominal = $nominal;
            }
            if ($nbl > 0 && (float) $record->nbl_amount <= 0) {
                $record->nbl_amount = $nbl;
            }
            if (filled($doc->receipt_proof) && empty($record->receipt_proof)) {
                $record->receipt_proof = trim((string) $doc->receipt_proof);
            }
            if (empty($record->period_label)) {
                $record->period_label = static::indonesianMonthUpper($date);
            }

            $record->save();

            return $record->fresh(['nbhItems']);
        }

        return static::create([
            'audit_document_id'       => $doc->id,
            'bap_date'                => $date->format('Y-m-d'),
            'business_entities'       => [$resolvedEntity],
            'primary_business_entity' => $resolvedEntity,
            'bank_burden_entity'      => $resolvedEntity,
            'salary_burden_entity'    => $resolvedEntity,
            'bap_number'              => $seq,
            'formatted_bap_number'    => $formattedNumber,
            'pic'                     => $pic,
            'store_code'              => $storeCode,
            'location_name'           => $locationName,
            'purpose'                 => $purpose,
            'receipt_proof'           => filled($doc->receipt_proof) ? trim((string) $doc->receipt_proof) : null,
            'so_result_types'         => $soTypes,
            'nominal'                 => $nominal,
            'nbl_amount'              => $nbl,
            'nbh_additional_amount'   => 0,
            'status'                  => self::STATUS_PENDING,
            'is_checked'              => false,
            'period_label'            => static::indonesianMonthUpper($date),
            'created_by'              => $doc->uploaded_by ?: $audit->auditor_id,
        ]);
    }

    /**
     * Sinkronisasi otomatis jadwal Audit yang nomor auditnya sudah berformat nomor BAP
     * (misal "408/INTERNAL AUDIT/AF/XII/2026") meskipun belum ada file dokumen BAP yang diunggah.
     */
    public static function syncFromAudit(Audit $audit): ?self
    {
        $auditNum = trim((string) ($audit->audit_number ?? ''));
        if (!preg_match('/^(\d{1,5})\s*\/\s*INTERNAL\s*AUDIT\//i', $auditNum, $m)) {
            return null;
        }

        // Skip if already synced (including soft-deleted records to respect manual deletion)
        if (static::withTrashed()->where('formatted_bap_number', $auditNum)->exists()) {
            return null;
        }

        $audit->loadMissing(['store', 'auditor', 'category', 'findings']);

        $seq = (int) $m[1];
        $date = $audit->audit_date
            ? Carbon::parse($audit->audit_date)
            : ($audit->created_at ? Carbon::parse($audit->created_at) : now());
        $resolvedEntity = static::detectEntityFromAudit($audit);

        $storeCode = $audit->store?->code ? mb_substr(strtoupper(trim((string) $audit->store->code)), 0, 255) : null;
        $locationName = trim((string) ($audit->store?->name ?: $audit->location ?: '')) ?: null;
        $pic = trim((string) ($audit->auditor?->name ?: '-'));
        $purpose = trim((string) ($audit->title ?: $audit->findings->first()?->finding ?: 'Pemeriksaan Audit'));
        $purpose = mb_substr($purpose, 0, 255);

        $nominal = (float) $audit->findings->sum('loss_amount');
        $nbl = (float) $audit->findings->sum('surplus_amount');

        $soTypes = ['NBH'];
        if ($nominal <= 0 && $nbl > 0) {
            $soTypes = ['NBL'];
        } elseif (
            $nominal <= 0
            && $audit->findings->isNotEmpty()
            && $audit->findings->every(fn ($f) => $f->severity === Finding::SEVERITY_KESESUAIAN)
        ) {
            $soTypes = ['KESESUAIAN'];
        } elseif ($nominal > 0 && $nbl > 0) {
            $soTypes = ['NBH', 'NBL'];
        }

        return static::create([
            'bap_date'                => $date->format('Y-m-d'),
            'business_entities'       => [$resolvedEntity],
            'primary_business_entity' => $resolvedEntity,
            'bank_burden_entity'      => $resolvedEntity,
            'salary_burden_entity'    => $resolvedEntity,
            'bap_number'              => $seq,
            'formatted_bap_number'    => $auditNum,
            'pic'                     => $pic,
            'store_code'              => $storeCode,
            'location_name'           => $locationName,
            'purpose'                 => $purpose,
            'so_result_types'         => $soTypes,
            'nominal'                 => $nominal,
            'nbl_amount'              => $nbl,
            'nbh_additional_amount'   => 0,
            'status'                  => self::STATUS_PENDING,
            'is_checked'              => false,
            'period_label'            => static::indonesianMonthUpper($date),
            'created_by'              => $audit->auditor_id,
        ]);
    }

    private static function detectEntityFromAudit(Audit $audit): string
    {
        $auditNum = strtoupper(trim((string) ($audit->audit_number ?? '')));

        if (preg_match('#/INTERNAL\s*AUDIT/(?:OPERATIONAL/)?([A-Z]+)/#', $auditNum, $m)) {
            $code = $m[1];
            $byCode = BusinessEntity::where('letter_code', $code)->value('name');
            if ($byCode) {
                return $byCode;
            }
            $codeFallback = [
                'AF'     => 'AUDIT FINANCE',
                'CS'     => 'CV. COMPLETE SELULAR',
                'CSN'    => 'PT COMPLETE SOLUSI NUSANTARA',
                'MSI'    => 'PT. MEDIA SELULAR INDONESIA',
                'SMI'    => 'PT. SATU MEDIA INDONESIA',
                'TOP'    => 'CV. TOP SELULAR',
                'MT'     => 'MAJU TECNOLOGI',
                'ONL'    => 'ONLINE',
                'ONLINE' => 'ONLINE',
                'RISM'   => 'PT. RETAIL INDONESIA SELALU MAJU',
                'TM'     => 'TOKO MAS / AFILIASI',
                'AEV'    => 'AUTOEV',
                'AUTOEV' => 'AUTOEV',
            ];
            if (isset($codeFallback[$code])) {
                return $codeFallback[$code];
            }
        }

        if ($audit->category && stripos((string) $audit->category->name, 'finance') !== false) {
            return 'AUDIT FINANCE';
        }

        $storeEntityRaw = trim((string) ($audit->store?->business_entity ?? ''));
        if ($storeEntityRaw !== '') {
            $first = trim(explode(',', $storeEntityRaw)[0]);
            if (strtoupper($first) === 'AUTO EV') {
                return 'AUTOEV';
            }
            $exact = BusinessEntity::where('name', $first)->value('name');
            if ($exact) {
                return $exact;
            }
        }

        return 'CV. COMPLETE SELULAR';
    }

    private static function detectEntityFromDocument(AuditDocument $doc, Audit $audit): string
    {
        $text = strtoupper(trim(($doc->title ?? '') . ' ' . ($doc->file_name ?? '')));
        $auditNum = strtoupper(trim((string) ($audit->audit_number ?? '')));

        $patterns = [
            '/\bAF\s*[-#:]?\s*\d+\b|\/INTERNAL\s*AUDIT\/AF\//'                                                        => 'AUDIT FINANCE',
            '/\bPT\.?\s*MSI\b|\bMSI\s*[-#:]?\s*\d+|\bGUDANG\s+.*?\bMSI\b|\bST\s+GCRB\s+MSI\b|\/INTERNAL\s*AUDIT\/MSI\//' => 'PT. MEDIA SELULAR INDONESIA',
            '/\bPT\.?\s*SMI\b|\bSMI\s*[-#:]?\s*\d+|\bGUDANG\s+.*?\bSMI\b|\/INTERNAL\s*AUDIT\/SMI\//'                 => 'PT. SATU MEDIA INDONESIA',
            '/\bCV\.?\s*TOP\b|\bTOP\s*[-#:]?\s*\d+|\bGUDANG\s+.*?\bTOP\b|\/INTERNAL\s*AUDIT\/TOP\//'                 => 'CV. TOP SELULAR',
            '/\bMAJU\b|\bCV\.?\s*MT\b|\bMT\s*[-#:]?\s*\d+\b|\bGUDANG\s+.*?\bMT\b|\bWMCRB\b|\bWMBDG\b|\/INTERNAL\s*AUDIT\/MT\//' => 'MAJU TECNOLOGI',
            '/\bCSN\s*[-#:]?\s*\d+\b|\bCOMPLETE\s+SOLUSI\s+NUSANTARA\b|\/INTERNAL\s*AUDIT\/CSN\//'                   => 'PT COMPLETE SOLUSI NUSANTARA',
            '/\bONLINE\b|\bONL\s*[-#:]?\s*\d+\b|\bON-[A-Z0-9]+\b|\/INTERNAL\s*AUDIT\/ONL\//'                          => 'ONLINE',
            '/\bCV\.?\s*CS\b|\bCVCS\b|\bCS\s+\d+\b|\/INTERNAL\s*AUDIT\/CS\//'                                        => 'CV. COMPLETE SELULAR',
        ];

        foreach ($patterns as $regex => $entityName) {
            if (preg_match($regex, $text)) {
                return $entityName;
            }
        }

        if (preg_match('#/INTERNAL\s*AUDIT/(?:OPERATIONAL/)?([A-Z]+)/#', $auditNum, $m)) {
            $code = $m[1];
            $byCode = BusinessEntity::where('letter_code', $code)->value('name');
            if ($byCode) {
                return $byCode;
            }
            $codeFallback = [
                'AF'     => 'AUDIT FINANCE',
                'CS'     => 'CV. COMPLETE SELULAR',
                'CSN'    => 'PT COMPLETE SOLUSI NUSANTARA',
                'MSI'    => 'PT. MEDIA SELULAR INDONESIA',
                'SMI'    => 'PT. SATU MEDIA INDONESIA',
                'TOP'    => 'CV. TOP SELULAR',
                'MT'     => 'MAJU TECNOLOGI',
                'ONL'    => 'ONLINE',
                'ONLINE' => 'ONLINE',
                'RISM'   => 'PT. RETAIL INDONESIA SELALU MAJU',
                'TM'     => 'TOKO MAS / AFILIASI',
                'AEV'    => 'AUTOEV',
                'AUTOEV' => 'AUTOEV',
            ];
            if (isset($codeFallback[$code])) {
                return $codeFallback[$code];
            }
        }

        $storeEntityRaw = trim((string) ($audit->store?->business_entity ?? ''));
        if ($storeEntityRaw !== '') {
            $first = trim(explode(',', $storeEntityRaw)[0]);
            if (strtoupper($first) === 'AUTO EV') {
                return 'AUTOEV';
            }
            $exact = BusinessEntity::where('name', $first)->value('name');
            if ($exact) {
                return $exact;
            }
        }

        return 'CV. COMPLETE SELULAR';
    }

    private static function auditNumberMatchesEntityCode(string $auditNumber, string $entityLetterCode): bool
    {
        if ($auditNumber === '' || $entityLetterCode === '' || strtoupper($entityLetterCode) === 'IA') {
            return true;
        }

        if (preg_match('#/INTERNAL\s*AUDIT/(?:OPERATIONAL/)?([A-Z]+)/#i', $auditNumber, $m)) {
            $codeInAudit = strtoupper($m[1]);
            $romanMonths = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
            if (!in_array($codeInAudit, $romanMonths, true) && $codeInAudit !== strtoupper($entityLetterCode)) {
                return false;
            }
        }

        return true;
    }

    private static function detectDateFromDocument(AuditDocument $doc, Audit $audit): Carbon
    {
        $text = ($doc->title ?? '') . ' ' . ($doc->file_name ?? '');
        if (preg_match('/\b(\d{1,2})[-](\d{1,2})[-](20\d{2})\b/', $text, $m)) {
            try {
                return Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1]);
            } catch (\Throwable) {
            }
        }

        return $audit->audit_date
            ? Carbon::parse($audit->audit_date)
            : ($doc->created_at ? Carbon::parse($doc->created_at) : now());
    }

    private static function detectSequenceFromDocument(
        AuditDocument $doc,
        Audit $audit,
        string $resolvedEntity,
        Carbon $date,
        bool $auditNumberMatchesEntity = true
    ): int {
        $auditNum = trim((string) ($audit->audit_number ?? ''));
        $auditBapDocsCount = $audit->documents()->where('document_type', 'BAP')->count();
        if ($auditBapDocsCount <= 1 && $auditNumberMatchesEntity && preg_match('/^(\d+)\s*\/\s*INTERNAL\s*AUDIT\//i', $auditNum, $m)) {
            return (int) $m[1];
        }

        $text = strtoupper(trim(($doc->title ?? '') . ' ' . ($doc->file_name ?? '')));
        // Avoid treating dd-mm-yyyy, dd/mm/yyyy, or yyyy-mm-dd date prefixes as BAP sequence numbers
        $dateRegex = '/\b(?:\d{1,2}[-\/]\d{1,2}[-\/]20\d{2}|20\d{2}[-\/]\d{1,2}[-\/]\d{1,2})\b/';
        $textNoDates = preg_replace($dateRegex, ' ', $text) ?? $text;
        $fileNoDates = preg_replace($dateRegex, ' ', trim((string) ($doc->file_name ?? ''))) ?? '';

        if (preg_match('/\b(?:MSI|SMI|TOP|MAJU|MT|ONL|ONLINE|CSN|AF|CS)\s*[-#:]?\s*(\d{1,4})\b/', $textNoDates, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/\bBAP\s*[-#:]?\s*(\d{1,4})\b/', $textNoDates, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/^(\d{1,4})\b/', trim($fileNoDates), $m)) {
            return (int) $m[1];
        }

        return static::nextNumberForEntity($resolvedEntity, $date->year);
    }

    /**
     * @return array<int, string>
     */
    private static function resolveSoTypesFromBap(Bap $bap): array
    {
        $totalLoss = (float) ($bap->total_loss ?? 0);
        $tpl = (string) ($bap->table_template ?? '');

        if ($tpl === 'write_off') {
            return $totalLoss > 0 ? ['NBH', 'WRITE OFF'] : ['WRITE OFF'];
        }
        if ($tpl === 'koreksi') {
            return $totalLoss > 0 ? ['NBH', 'KOREKSI'] : ['KOREKSI'];
        }
        if ($tpl === 'plus_minus' && $totalLoss <= 0) {
            return ['KESESUAIAN'];
        }

        return $totalLoss > 0 ? ['NBH'] : ['KESESUAIAN'];
    }
}
