<?php

declare(strict_types=1);

namespace App\Presentation\Http\Requests\Barometro;

use App\Models\BarometroPublicacion;
use App\Presentation\Http\Requests\Publicacion\PublicationInputRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BarometroPublicacionFiltersRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = PublicationInputRules::pagination() + ['q' => PublicationInputRules::text(200)];

        if ($this->routeIs('barometro.admin.publicaciones.index')) {
            $rules['estado'] = ['nullable', Rule::in(BarometroPublicacion::STATES)];
        }

        return $rules;
    }
}
