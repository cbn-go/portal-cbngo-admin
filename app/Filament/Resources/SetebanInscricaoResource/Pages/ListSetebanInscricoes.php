<?php

namespace App\Filament\Resources\SetebanInscricaoResource\Pages;

use App\Filament\Resources\SetebanInscricaoResource;
use App\Models\SetebanInscricao;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListSetebanInscricoes extends ListRecords
{
    protected static string $resource = SetebanInscricaoResource::class;

    public function getSubheading(): string
    {
        return SetebanInscricao::lgpdNotice();
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * Salva na sessão o contexto de filtros/busca da listagem para a navegação
     * anterior/próxima na ficha de detalhe.
     */
    protected function applyFiltersToTableQuery(Builder $query): Builder
    {
        session()->put(SetebanInscricaoResource::LIST_CONTEXT_SESSION_KEY, [
            'filters' => $this->tableFilters ?? [],
            'search' => $this->getTableSearch(),
        ]);

        return parent::applyFiltersToTableQuery($query);
    }

    /**
     * Quando o termo de busca contém apenas caracteres de telefone (ex.: "(62) 98163-1570",
     * "+55 (62) 98163-1570", "62981631570" ou "99222-3344"), normaliza a string inteira
     * antes do split por espaços do Filament para permitir DDI +55 e aproveitar o índice
     * em `whatsapp_digits`.
     */
    protected function applyGlobalSearchToTableQuery(Builder $query): Builder
    {
        $search = $this->getTableSearch();

        if (blank($search)) {
            return $query;
        }

        if (preg_match('/^[\d\s()+\-.]+$/', $search) === 1) {
            $digits = SetebanInscricao::normalizeWhatsappSearchDigits($search);

            if ($digits !== '') {
                return $query->where(function (Builder $subQuery) use ($digits, $search): void {
                    if (strlen($digits) === 11) {
                        $subQuery->where('seteban_inscricoes.whatsapp_digits', $digits);
                    } else {
                        $subQuery->where('seteban_inscricoes.whatsapp_digits', 'like', '%'.$digits.'%');
                    }

                    $subQuery->orWhere('seteban_inscricoes.nome', 'like', '%'.$search.'%')
                        ->orWhere('seteban_inscricoes.email', 'like', '%'.$search.'%');
                });
            }
        }

        return parent::applyGlobalSearchToTableQuery($query);
    }
}
