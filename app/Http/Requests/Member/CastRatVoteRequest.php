<?php

namespace App\Http\Requests\Member;

use App\Models\RatAgendaItem;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CastRatVoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'choice' => ['required', 'string', Rule::in([RatAgendaItem::CHOICE_FOR, RatAgendaItem::CHOICE_AGAINST, RatAgendaItem::CHOICE_ABSTAIN])],
        ];
    }
}
