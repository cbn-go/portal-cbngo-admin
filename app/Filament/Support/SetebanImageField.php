<?php

namespace App\Filament\Support;

use Closure;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;

/**
 * Componentes Filament padronizados para upload de imagens no módulo "SETEBAN — Site".
 * Reutilizável em SetebanMidiaResource, Unidades (#146), Blog (#151) e demais cadastros.
 */
class SetebanImageField
{
    public static function upload(
        string $name = 'caminho_original',
        string $directory = 'midias',
        bool $required = true,
        string $label = 'Imagem',
    ): FileUpload {
        $disk = (string) config('seteban.images.disk', 'seteban');
        /** @var list<string> $acceptedMimeTypes */
        $acceptedMimeTypes = config('seteban.images.accepted_mime_types', ['image/jpeg', 'image/png', 'image/webp']);
        $maxSizeKb = (int) config('seteban.images.max_size_kb', 5120);
        $minWidth = (int) config('seteban.images.min_width', 400);
        $minHeight = (int) config('seteban.images.min_height', 300);
        $maxDimension = (int) config('seteban.images.max_dimension', 1600);

        $field = FileUpload::make($name)
            ->label($label)
            ->image()
            ->disk($disk)
            ->directory($directory)
            ->visibility('public')
            ->acceptedFileTypes($acceptedMimeTypes)
            ->maxSize($maxSizeKb)
            ->rules([
                "dimensions:min_width={$minWidth},min_height={$minHeight}",
            ])
            ->helperText(
                'Formatos aceitos: JPG, PNG ou WebP. Máximo '.round($maxSizeKb / 1024, 1)." MB, mínimo {$minWidth}×{$minHeight} px. Uma versão otimizada em WebP (até {$maxDimension} px) é gerada automaticamente."
            );

        if ($required) {
            $field->required();
        }

        return $field;
    }

    public static function altText(
        string $name = 'texto_alternativo',
        bool $required = true,
        string $label = 'Texto alternativo (acessibilidade)',
    ): TextInput {
        $min = (int) config('seteban.images.alt_text_min_length', 5);
        $max = (int) config('seteban.images.alt_text_max_length', 255);

        $field = TextInput::make($name)
            ->label($label)
            ->maxLength($max)
            ->rules([
                fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($min, $required): void {
                    $trimmed = trim((string) $value);

                    if ($trimmed === '') {
                        if ($required) {
                            $fail('O texto alternativo da imagem é obrigatório.');
                        }

                        return;
                    }

                    if (mb_strlen($trimmed) < $min) {
                        $fail("O texto alternativo deve ter pelo menos {$min} caracteres.");
                    }
                },
            ])
            ->helperText('Obrigatório para leitores de tela e SEO. Descreva o que aparece na imagem de forma objetiva.');

        if ($required) {
            $field->required();
        }

        return $field;
    }
}
