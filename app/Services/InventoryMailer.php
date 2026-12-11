<?php

namespace App\Services;

use App\Mail\InventoryCreatedMail;
use App\Mail\InventoryTransferredMail;
use App\Models\Employee;
use App\Models\Inventory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use stdClass;

class InventoryMailer
{
    const CC_SETTINGS_PATH = 'settings/inventory_mail_cc.json';

    /**
     * Notify assignee that an inventory record was created.
     *
     * @return array{sent: bool, skipped: bool, message: string|null}
     */
    public function notifyCreated(Inventory $inventory): array
    {
        if (!$this->shouldNotify($inventory)) {
            return [
                'sent' => false,
                'skipped' => true,
                'message' => 'Inventory saved but email not sent (asset type is not enabled for notification)',
            ];
        }

        $payload = $this->buildPayload($inventory);
        $to = $this->resolveEmployeeEmail($inventory->employee_id);

        if ($to === null) {
            return [
                'sent' => false,
                'skipped' => true,
                'message' => 'Inventory saved but email not sent (employee has no valid email)',
            ];
        }

        return $this->sendMailable(new InventoryCreatedMail($payload), $to, $this->defaultCc());
    }

    /**
     * Notify new assignee and previous owner that inventory was transferred.
     *
     * @return array{sent: bool, skipped: bool, message: string|null}
     */
    public function notifyTransferred(Inventory $oldInventory, Inventory $newInventory): array
    {
        if (!$this->shouldNotify($newInventory)) {
            return [
                'sent' => false,
                'skipped' => true,
                'message' => 'Inventory transferred but email not sent (asset type is not enabled for notification)',
            ];
        }

        $payload = $this->buildPayload($newInventory);
        $fromPayload = $this->buildPayload($oldInventory);

        $toEmails = [];
        $newEmail = $this->resolveEmployeeEmail($newInventory->employee_id);
        $previousEmail = $this->resolveEmployeeEmail($oldInventory->employee_id);

        if ($newEmail !== null) {
            $toEmails[] = $newEmail;
        }
        if ($previousEmail !== null && $previousEmail !== $newEmail) {
            $toEmails[] = $previousEmail;
        }

        if (empty($toEmails)) {
            return [
                'sent' => false,
                'skipped' => true,
                'message' => 'Inventory transferred but email not sent (new and previous employees have no valid email)',
            ];
        }

        $result = $this->sendMailable(
            new InventoryTransferredMail($payload, $fromPayload),
            $toEmails,
            $this->defaultCc()
        );

        if ($result['sent'] && ($newEmail === null || $previousEmail === null)) {
            $missing = $newEmail === null ? 'new assignee' : 'previous owner';
            $result['message'] = 'Inventory transferred; email sent but skipped ' . $missing . ' (no valid email)';
        }

        return $result;
    }

    /**
     * Build view payload for preview or send-test.
     *
     * @return array{inventory: object, fromInventory: object|null}
     */
    public function previewData(string $type, int $inventoryId, ?int $fromInventoryId = null): array
    {
        $inventory = Inventory::findOrFail($inventoryId);
        $payload = $this->buildPayload($inventory);

        $fromPayload = null;
        if ($type === 'transferred') {
            if ($fromInventoryId) {
                $fromInventory = Inventory::find($fromInventoryId);
                $fromPayload = $fromInventory ? $this->buildPayload($fromInventory) : null;
            }
        }

        return [
            'inventory' => $payload,
            'fromInventory' => $fromPayload,
        ];
    }

    /**
     * Send a test email to custom recipients using real inventory data.
     *
     * @param  string|array  $to
     * @param  string|array|null  $cc
     * @return array{sent: bool, skipped: bool, message: string|null}
     */
    public function sendTest(string $type, int $inventoryId, $to, $cc = null, ?int $fromInventoryId = null): array
    {
        $data = $this->previewData($type, $inventoryId, $fromInventoryId);
        $toEmails = $this->normalizeEmails($to);
        $ccEmails = $this->normalizeEmails($cc ?? []);

        if (empty($toEmails)) {
            return [
                'sent' => false,
                'skipped' => true,
                'message' => 'No valid TO email address provided',
            ];
        }

        if ($type === 'transferred') {
            $mailable = new InventoryTransferredMail($data['inventory'], $data['fromInventory']);
        } else {
            $mailable = new InventoryCreatedMail($data['inventory']);
        }

        return $this->sendMailable($mailable, $toEmails, $ccEmails);
    }

    /**
     * Flatten inventory + relations into a plain object for Blade views.
     */
    public function buildPayload(Inventory $inventory): object
    {
        $inventory->loadMissing(['asset', 'brand', 'project', 'department', 'location', 'employee']);

        $payload = new stdClass();
        $payload->id = $inventory->id;
        $payload->inventory_no = $inventory->inventory_no;
        $payload->input_date = $inventory->input_date;
        $payload->model_asset = $inventory->model_asset;
        $payload->serial_no = $inventory->serial_no;
        $payload->part_no = $inventory->part_no;
        $payload->po_no = $inventory->po_no;
        $payload->quantity = $inventory->quantity;
        $payload->remarks = $inventory->remarks;
        $payload->inventory_status = $inventory->inventory_status;
        $payload->transfer_status = $inventory->transfer_status;
        $payload->reference_no = $inventory->reference_no;
        $payload->reference_date = $inventory->reference_date;
        $payload->asset_name = optional($inventory->asset)->asset_name;
        $payload->brand_name = optional($inventory->brand)->brand_name;
        $payload->project_code = optional($inventory->project)->project_code;
        $payload->project_name = optional($inventory->project)->project_name;
        $payload->dept_name = optional($inventory->department)->dept_name;
        $payload->location_name = optional($inventory->location)->location_name;
        $payload->employee_name = optional($inventory->employee)->fullname;
        $payload->employee_nik = optional($inventory->employee)->nik;
        $payload->employee_email = optional($inventory->employee)->email;

        return $payload;
    }

    /**
     * Production CC list managed from email-debug page.
     * Falls back to config/INVENTORY_MAIL_CC only when no saved settings exist yet.
     *
     * @return string[]
     */
    public function defaultCc(): array
    {
        $settings = $this->readSettings();
        if ($settings !== null) {
            return $this->normalizeEmails($settings['emails'] ?? []);
        }

        $cc = config('mail.inventory_cc', []);

        return $this->normalizeEmails(is_array($cc) ? $cc : []);
    }

    /**
     * Asset types allowed to trigger production email.
     * null means the filter has not been saved yet, so every asset type is allowed.
     *
     * @return int[]|null
     */
    public function notifyAssetIds(): ?array
    {
        $settings = $this->readSettings();
        if ($settings === null || !array_key_exists('asset_ids', $settings)) {
            return null;
        }

        $ids = array_map('intval', (array) $settings['asset_ids']);

        return array_values(array_unique(array_filter($ids)));
    }

    public function shouldNotify(Inventory $inventory): bool
    {
        $allowed = $this->notifyAssetIds();
        if ($allowed === null) {
            return true;
        }

        return in_array((int) $inventory->asset_id, $allowed, true);
    }

    /**
     * Persist CC list and allowed asset types from the email-debug page.
     *
     * @param  mixed  $emails
     * @param  mixed  $assetIds
     * @return array{emails: string[], asset_ids: int[]}
     */
    public function saveSettings($emails, $assetIds): array
    {
        $normalizedEmails = $this->normalizeEmails($emails);
        $normalizedAssetIds = array_values(array_unique(array_filter(array_map('intval', (array) $assetIds))));

        $this->writeSettings([
            'emails' => $normalizedEmails,
            'asset_ids' => $normalizedAssetIds,
        ]);

        return [
            'emails' => $normalizedEmails,
            'asset_ids' => $normalizedAssetIds,
        ];
    }

    /**
     * Persist CC list from admin email-debug settings.
     *
     * @param  mixed  $emails
     * @return string[]
     */
    public function saveCc($emails): array
    {
        $settings = $this->readSettings() ?? [];
        $payload = ['emails' => $this->normalizeEmails($emails)];
        if (array_key_exists('asset_ids', $settings)) {
            $payload['asset_ids'] = $settings['asset_ids'];
        }

        $this->writeSettings($payload);

        return $payload['emails'];
    }

    /**
     * Whether CC is currently driven by saved admin settings (not env fallback).
     */
    public function hasSavedCcSettings(): bool
    {
        return Storage::disk('local')->exists(self::CC_SETTINGS_PATH);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function readSettings(): ?array
    {
        if (!Storage::disk('local')->exists(self::CC_SETTINGS_PATH)) {
            return null;
        }

        $decoded = json_decode(Storage::disk('local')->get(self::CC_SETTINGS_PATH), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    protected function writeSettings(array $settings): void
    {
        Storage::disk('local')->put(
            self::CC_SETTINGS_PATH,
            json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * @param  mixed  $emails
     * @return string[]
     */
    public function normalizeEmails($emails): array
    {
        if (is_string($emails)) {
            $emails = preg_split('/[,\n\r]+/', $emails) ?: [];
        }

        if (!is_array($emails)) {
            return [];
        }

        $valid = [];
        foreach ($emails as $email) {
            $email = trim((string) $email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $valid[] = $email;
            }
        }

        return array_values(array_unique($valid));
    }

    protected function resolveEmployeeEmail(?int $employeeId): ?string
    {
        if (!$employeeId) {
            return null;
        }

        $employee = Employee::find($employeeId);
        if (!$employee || empty($employee->email)) {
            return null;
        }

        $email = trim($employee->email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /**
     * @param  string|string[]  $to
     * @param  string[]  $cc
     * @return array{sent: bool, skipped: bool, message: string|null}
     */
    protected function sendMailable($mailable, $to, array $cc = []): array
    {
        try {
            $mail = Mail::to($to);
            if (!empty($cc)) {
                $mail->cc($cc);
            }
            $mail->send($mailable);

            return [
                'sent' => true,
                'skipped' => false,
                'message' => null,
            ];
        } catch (\Exception $e) {
            Log::error('Inventory email notification failed: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return [
                'sent' => false,
                'skipped' => false,
                'message' => 'Inventory saved but email failed: ' . $e->getMessage(),
            ];
        }
    }
}
