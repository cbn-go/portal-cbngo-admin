<?php

namespace Database\Seeders;

use App\Enums\SetebanUnidadeTipo;
use App\Models\SetebanUnidade;
use Illuminate\Database\Seeder;

/**
 * Reproduz de forma idempotente as 5 unidades atuais de
 * `cbn-go/site-seteban-go/content/dados/unidades.json`.
 */
class SetebanUnidadeSeeder extends Seeder
{
    public function run(): void
    {
        $unidades = [
            [
                'slug' => 'sede',
                'nome' => 'Sede — Goiânia',
                'tipo' => SetebanUnidadeTipo::SEDE,
                'vinculada_a' => null,
                'igreja' => 'IV Igreja Batista em Goiânia',
                'logradouro' => 'Av. Independência, nº 4565',
                'bairro' => 'Setor Central',
                'cidade' => 'Goiânia',
                'uf' => 'GO',
                'cep' => '74045-010',
                'direcao' => 'Pr. Lucas Meireles de Assis',
                'telefone' => null,
                'whatsapp' => '(62) 98163-1570',
                'email' => 'secretaria@setebango.com.br',
                'foto_caminho' => '/img/fotos/sede-fachada-iv-igreja-batista.jpg',
                'foto_original' => null,
                'foto_alt' => 'Fachada da IV Igreja Batista em Goiânia, onde funciona a sede do SETEBAN-GO',
                'foto_largura' => 688,
                'foto_altura' => 560,
                'ordem' => 1,
                'ativa' => true,
            ],
            [
                'slug' => 'renovo',
                'nome' => 'Extensão Renovo — Goiânia',
                'tipo' => SetebanUnidadeTipo::EXTENSAO,
                'vinculada_a' => 'sede',
                'igreja' => 'Igreja Batista Nacional Renovo',
                'logradouro' => 'Av. Presidente Bernardes, Qd. 11, Lt. 16, nº 148',
                'bairro' => 'Jardim Presidente',
                'cidade' => 'Goiânia',
                'uf' => 'GO',
                'cep' => '74353-050',
                'direcao' => null,
                'telefone' => null,
                'whatsapp' => '(62) 99370-3446',
                'email' => 'setebangoiasextensaorenovo@gmail.com',
                'foto_caminho' => null,
                'foto_original' => null,
                'foto_alt' => null,
                'foto_largura' => null,
                'foto_altura' => null,
                'ordem' => 2,
                'ativa' => true,
            ],
            [
                'slug' => 'filadelfia',
                'nome' => 'Extensão Filadélfia — Goiânia',
                'tipo' => SetebanUnidadeTipo::EXTENSAO,
                'vinculada_a' => 'sede',
                'igreja' => 'Igreja Batista Nacional Filadélfia',
                'logradouro' => 'Rua Inhanduí, nº 87',
                'bairro' => 'Jardim Califórnia',
                'cidade' => 'Goiânia',
                'uf' => 'GO',
                'cep' => '74735-100',
                'direcao' => null,
                'telefone' => '(62) 3284-2899',
                'whatsapp' => null,
                'email' => 'sec.ext01@setebango.com.br',
                'foto_caminho' => null,
                'foto_original' => null,
                'foto_alt' => null,
                'foto_largura' => null,
                'foto_altura' => null,
                'ordem' => 3,
                'ativa' => true,
            ],
            [
                'slug' => 'anapolis',
                'nome' => 'Extensão Anápolis',
                'tipo' => SetebanUnidadeTipo::EXTENSAO,
                'vinculada_a' => null,
                'igreja' => null,
                'logradouro' => 'Av. Presidente Kennedy, nº 39',
                'bairro' => 'Maracanã',
                'cidade' => 'Anápolis',
                'uf' => 'GO',
                'cep' => '75040-040',
                'direcao' => 'Pr. Jesus Aparecido dos Santos Silva',
                'telefone' => null,
                'whatsapp' => null,
                'email' => null,
                'foto_caminho' => null,
                'foto_original' => null,
                'foto_alt' => null,
                'foto_largura' => null,
                'foto_altura' => null,
                'ordem' => 4,
                'ativa' => true,
            ],
            [
                'slug' => 'rio-verde',
                'nome' => 'Extensão Rio Verde',
                'tipo' => SetebanUnidadeTipo::EXTENSAO,
                'vinculada_a' => null,
                'igreja' => null,
                'logradouro' => 'Rua Sebastião Freitas da Silva, nº 36',
                'bairro' => 'Vila Amália',
                'cidade' => 'Rio Verde',
                'uf' => 'GO',
                'cep' => '75906-252',
                'direcao' => 'Pr. Antônio Ulisses Azeredo',
                'telefone' => null,
                'whatsapp' => null,
                'email' => null,
                'foto_caminho' => null,
                'foto_original' => null,
                'foto_alt' => null,
                'foto_largura' => null,
                'foto_altura' => null,
                'ordem' => 5,
                'ativa' => true,
            ],
        ];

        foreach ($unidades as $dados) {
            $slug = $dados['slug'];
            unset($dados['slug']);

            SetebanUnidade::query()->firstOrCreate(
                ['slug' => $slug],
                $dados,
            );
        }
    }
}
