<?php

namespace App\Http\Requests\Courier;

use App\Models\DeliveryTracking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateDeliveryStatusRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Get order_id from route parameter
        $orderId = $this->route('id');
        $requestedStatus = $this->input('status');

        // Photo is required for picked_up and delivered (not for on_hold)
        $photoRule = 'nullable';
        if (in_array($requestedStatus, ['picked_up', 'delivered'], true)) {
            $photoRule = 'required';
        }

        return [
            'status' => ['required', 'in:picked_up,on_the_way,arrived,delivered,on_hold'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'photo' => [$photoRule, 'image', 'mimes:jpeg,png,jpg', 'max:2048'],
            'notes' => ['nullable', 'string', 'max:500'], // Notes khusus untuk on_hold
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $orderId = $this->route('id');
            $newStatus = $this->input('status');

            if (!$orderId || !$newStatus) {
                return;
            }

            // Get current latest status
            $currentStatus = DeliveryTracking::getLatestStatusForOrder((int) $orderId);

            // If no tracking exists yet, check if order has courier assigned
            // In this case, current status is considered 'assigned'
            if ($currentStatus === null) {
                // Check if this is the first status update (should be picked_up)
                if ($newStatus !== DeliveryTracking::STATUS_PICKED_UP) {
                    $validator->errors()->add(
                        'status',
                        'Status pertama harus "picked_up". Silakan update status menjadi picked_up terlebih dahulu.'
                    );
                    return;
                }
                // Set current status as 'assigned' for validation
                $currentStatus = DeliveryTracking::STATUS_ASSIGNED;
            }

            // Validate status transition (pass orderId for on_hold handling)
            if (!DeliveryTracking::isValidStatusTransition($currentStatus, $newStatus, (int) $orderId)) {
                $validNextStatuses = DeliveryTracking::getValidNextStatuses($currentStatus, (int) $orderId);
                $validNextStatusesText = implode('", "', $validNextStatuses);

                if (empty($validNextStatuses)) {
                    $validator->errors()->add(
                        'status',
                        "Status tidak dapat diupdate. Order sudah mencapai status akhir."
                    );
                } else {
                    $currentStatusLabel = match ($currentStatus) {
                        'assigned' => 'assigned (baru di-assign)',
                        'picked_up' => 'picked_up (sudah diambil)',
                        'on_the_way' => 'on_the_way (sedang dalam perjalanan)',
                        'arrived' => 'arrived (sudah sampai)',
                        'delivered' => 'delivered (sudah diterima)',
                        'on_hold' => 'on_hold (pengiriman ditunda)',
                        default => $currentStatus,
                    };

                    $validator->errors()->add(
                        'status',
                        "Status tidak dapat diubah dari \"{$currentStatusLabel}\" ke \"{$newStatus}\". " .
                            "Status berikutnya yang valid: \"" . $validNextStatusesText . "\""
                    );
                }
            }

            // Validate photo requirement (on_hold tidak memerlukan foto)
            if (DeliveryTracking::isPhotoRequired($newStatus) && !$this->hasFile('photo')) {
                $photoRequirement = match ($newStatus) {
                    'picked_up' => 'bukti pengambilan paket',
                    'delivered' => 'bukti pengiriman',
                    default => 'foto',
                };

                $validator->errors()->add(
                    'photo',
                    "Foto {$photoRequirement} wajib diupload untuk status \"{$newStatus}\""
                );
            }

            // Validate notes untuk on_hold (disarankan ada alasan)
            if ($newStatus === DeliveryTracking::STATUS_ON_HOLD && empty($this->input('notes'))) {
                $validator->errors()->add(
                    'notes',
                    "Catatan alasan penundaan wajib diisi untuk status \"on_hold\" (contoh: hujan, jalan macet, dll)"
                );
            }
        });
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Status pengiriman wajib diisi',
            'status.in' => 'Status pengiriman tidak valid. Pilih: picked_up, on_the_way, arrived, delivered, atau on_hold',
            'latitude.numeric' => 'Latitude harus berupa angka',
            'latitude.between' => 'Latitude harus antara -90 sampai 90',
            'longitude.numeric' => 'Longitude harus berupa angka',
            'longitude.between' => 'Longitude harus antara -180 sampai 180',
            'photo.required' => 'Foto wajib diupload untuk status ini',
            'photo.image' => 'Foto harus berupa gambar',
            'photo.mimes' => 'Foto harus berformat jpeg, png, atau jpg',
            'photo.max' => 'Foto maksimal 2MB',
            'notes.string' => 'Catatan harus berupa teks',
            'notes.max' => 'Catatan maksimal 500 karakter',
        ];
    }
}
