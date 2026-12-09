@if ($preview === null)
    <p class="text-sm text-gray-500">Envie um arquivo CSV na etapa anterior para visualizar a prévia.</p>
@elseif (! $preview->valido)
    <div class="rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800">
        <p class="font-semibold">Foram encontrados {{ count($preview->erros) }} erro(s) no CSV:</p>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            @foreach ($preview->erros as $erro)
                <li>{{ $erro['motivo'] }}</li>
            @endforeach
        </ul>
    </div>
@else
    <div class="space-y-3 text-sm">
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-emerald-900">
            <p class="font-semibold">
                {{ count($preview->disciplinas) }} disciplina(s) pronta(s) para importação
                · Carga horária somada: {{ $preview->cargaHorariaCalculada }} h
            </p>
            @if ($preview->metadadosCurso !== [])
                <p class="mt-1 text-xs">
                    Metadados detectados para atualização no curso:
                    {{ implode(', ', array_keys($preview->metadadosCurso)) }}.
                </p>
            @endif
        </div>

        <div class="max-h-64 overflow-y-auto rounded-lg border border-gray-200">
            <table class="min-w-full divide-y divide-gray-200 text-left text-xs">
                <thead class="bg-gray-50 font-semibold text-gray-700">
                    <tr>
                        <th class="px-3 py-2">Ordem</th>
                        <th class="px-3 py-2">Semestre</th>
                        <th class="px-3 py-2">Disciplina</th>
                        <th class="px-3 py-2">Carga</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @foreach (array_slice($preview->disciplinas, 0, 50) as $row)
                        <tr>
                            <td class="px-3 py-1.5">{{ $row['ordem'] }}</td>
                            <td class="px-3 py-1.5">{{ $row['semestre'] !== null ? $row['semestre'].'º' : 'A definir' }}</td>
                            <td class="px-3 py-1.5 font-medium">{{ $row['nome'] }}</td>
                            <td class="px-3 py-1.5">{{ $row['carga_horaria'] !== null ? $row['carga_horaria'].' h' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
