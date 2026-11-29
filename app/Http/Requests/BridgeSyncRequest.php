<?php

namespace App\Http\Requests;

use App\Models\BrokerRawDeal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Payload pushed by the MT5 bridge. Numbers may be JSON numbers or numeric
 * strings; times are MT5 server times (seconds) with the server's UTC offset.
 */
class BridgeSyncRequest extends FormRequest
{
    public const MAX_DEALS = 2000;

    public const MAX_POSITIONS = 500;

    private const NUM = 'regex:/^-?\d{1,18}(\.\d{1,10})?$/';

    public function authorize(): bool
    {
        return $this->attributes->get('trading_account') !== null;
    }

    public function rules(): array
    {
        $id = ['required', 'regex:/^\d{1,20}$/'];

        return [
            'trigger' => ['nullable', Rule::in(['auto', 'manual'])],
            'bridge.type' => ['nullable', Rule::in(['python', 'mql5_ea'])],
            'bridge.version' => ['nullable', 'string', 'max:30'],

            'account' => ['required', 'array'],
            'account.login' => $id,
            'account.server' => ['nullable', 'string', 'max:100'],
            'account.currency' => ['nullable', 'string', 'size:3'],
            'account.balance' => ['required', self::NUM],
            'account.equity' => ['required', self::NUM],
            'account.leverage' => ['nullable', 'integer', 'between:1,10000'],
            'account.utc_offset_seconds' => ['required', 'integer', 'between:-50400,50400'],

            'deals' => ['nullable', 'array', 'max:'.self::MAX_DEALS],
            'deals.*.ticket' => $id,
            'deals.*.order' => ['nullable', 'regex:/^\d{1,20}$/'],
            'deals.*.position_id' => ['nullable', 'regex:/^\d{1,20}$/'],
            'deals.*.symbol' => ['nullable', 'string', 'max:50'],
            'deals.*.type' => ['required', Rule::in(BrokerRawDeal::TYPES)],
            'deals.*.entry' => ['required', Rule::in(BrokerRawDeal::ENTRIES)],
            'deals.*.volume' => ['required', self::NUM],
            'deals.*.price' => ['required', self::NUM],
            'deals.*.profit' => ['required', self::NUM],
            'deals.*.commission' => ['nullable', self::NUM],
            'deals.*.swap' => ['nullable', self::NUM],
            'deals.*.fee' => ['nullable', self::NUM],
            'deals.*.sl' => ['nullable', self::NUM],
            'deals.*.tp' => ['nullable', self::NUM],
            'deals.*.magic' => ['nullable', 'regex:/^\d{1,20}$/'],
            'deals.*.comment' => ['nullable', 'string', 'max:255'],
            'deals.*.time' => ['required', 'integer', 'min:0'],
            'deals.*.time_msc' => ['nullable', 'integer', 'min:0'],

            'positions' => ['nullable', 'array', 'max:'.self::MAX_POSITIONS],
            'positions.*.ticket' => $id,
            'positions.*.symbol' => ['required', 'string', 'max:50'],
            'positions.*.type' => ['required', Rule::in(['buy', 'sell'])],
            'positions.*.volume' => ['required', self::NUM],
            'positions.*.price_open' => ['required', self::NUM],
            'positions.*.sl' => ['nullable', self::NUM],
            'positions.*.tp' => ['nullable', self::NUM],
            'positions.*.time' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * Trade deals must belong to a position and a symbol.
     */
    public function after(): array
    {
        return [function ($validator) {
            foreach ((array) $this->input('deals', []) as $i => $deal) {
                if (in_array($deal['type'] ?? null, BrokerRawDeal::TRADE_TYPES, true)
                    && (empty($deal['position_id']) || empty($deal['symbol']))) {
                    $validator->errors()->add("deals.{$i}.position_id", 'Buy/sell deals need a position_id and symbol.');
                }
            }
        }];
    }
}
