<?php

namespace App\Http\Requests;

use App\Support\BtnSignatureVerifier;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class BtnVaPaymentCallbackRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return ! (bool) config('services.btn.callback_signature_verification', true)
            || BtnSignatureVerifier::verifyVaPaymentCallback($this);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'partnerServiceId' => ['required', 'string', 'regex:/^\d{5,8}$/'],
            'customerNo' => ['required', 'string', 'regex:/^\d{1,12}$/'],
            'virtualAccountNo' => ['required', 'string', 'regex:/^\d{6,28}$/'],
            'virtualAccountName' => ['nullable', 'string', 'max:255'],
            'trxId' => ['required', 'string', 'max:255'],
            'paymentRequestId' => ['required', 'string', 'max:255'],
            'paidAmount' => ['required', 'array'],
            'paidAmount.value' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)\.\d{2}$/', 'not_in:0.00'],
            'paidAmount.currency' => ['required', 'string', 'in:IDR'],
            'trxDateTime' => ['nullable', 'date'],
            'referenceNo' => ['nullable', 'string', 'max:255'],
            'journalNum' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(response()->json([
            'responseCode' => '4002501',
            'responseMessage' => $validator->errors()->first(),
        ], 400));
    }

    protected function failedAuthorization(): never
    {
        throw new HttpResponseException(response()->json([
            'responseCode' => '4012501',
            'responseMessage' => 'Invalid Signature',
        ], 401));
    }
}
