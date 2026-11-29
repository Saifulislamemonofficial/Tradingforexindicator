<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Schema;

/**
 * Platform-wide settings edited in /admin/settings. Values are stored as
 * JSON; unknown keys are rejected so typos cannot create silent settings.
 */
class PlatformSettings
{
    /** @var array<string, mixed>|null */
    private ?array $loaded = null;

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'registration_open' => true,
            'support_email' => null,
            'announcement' => null,
            'payments_enabled' => true,
            'payment_instructions' => 'Send the exact amount, then enter the transaction ID below. Your plan is activated after we verify the payment, usually within 24 hours.',
            'payment_methods' => [
                ['key' => 'bkash', 'name' => 'bKash', 'account' => null, 'instructions' => 'Use "Send Money" to the number above and keep the transaction ID (TrxID).', 'enabled' => false],
                ['key' => 'nagad', 'name' => 'Nagad', 'account' => null, 'instructions' => 'Use "Send Money" to the number above and keep the transaction ID.', 'enabled' => false],
                ['key' => 'bank', 'name' => 'Bank transfer', 'account' => null, 'instructions' => 'Use your email address as the payment reference.', 'enabled' => false],
            ],
        ];
    }

    public function get(string $key): mixed
    {
        $this->assertKnown($key);

        return array_key_exists($key, $this->all()) ? $this->all()[$key] : self::defaults()[$key];
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->loaded === null) {
            $stored = Schema::hasTable('platform_settings')
                ? PlatformSetting::query()->pluck('value', 'key')->map(fn ($v) => json_decode((string) $v, true))->all()
                : [];
            $this->loaded = array_merge(self::defaults(), array_intersect_key($stored, self::defaults()));
        }

        return $this->loaded;
    }

    public function set(string $key, mixed $value): void
    {
        $this->assertKnown($key);
        PlatformSetting::query()->updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
        $this->loaded = null;
    }

    public function registrationOpen(): bool
    {
        return (bool) $this->get('registration_open');
    }

    /**
     * Enabled offline payment methods that have account details filled in.
     *
     * @return list<array{key: string, name: string, account: ?string, instructions: ?string, enabled: bool}>
     */
    public function paymentMethods(): array
    {
        return array_values(array_filter(
            (array) $this->get('payment_methods'),
            fn ($m) => ! empty($m['enabled']) && filled($m['account'] ?? null),
        ));
    }

    /**
     * Display name of a payment method key (falls back to the key).
     */
    public function methodName(string $key): string
    {
        foreach ((array) $this->get('payment_methods') as $method) {
            if (($method['key'] ?? null) === $key) {
                return (string) ($method['name'] ?: $key);
            }
        }

        return $key;
    }

    private function assertKnown(string $key): void
    {
        if (! array_key_exists($key, self::defaults())) {
            throw new \InvalidArgumentException("Unknown platform setting [{$key}].");
        }
    }
}
