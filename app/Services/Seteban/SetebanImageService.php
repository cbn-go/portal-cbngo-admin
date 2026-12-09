<?php

namespace App\Services\Seteban;

use App\DTOs\Seteban\ProcessedSetebanImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Valida, redimensiona (até 1600 px sem ampliar) e gerencia imagens no disco dedicado `seteban`.
 */
class SetebanImageService
{
    public function diskName(): string
    {
        return (string) config('seteban.images.disk', 'seteban');
    }

    public function disk(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    public function publicUrl(string $path): string
    {
        $cleanPath = ltrim($path, '/');
        $baseUrl = rtrim((string) config("filesystems.disks.{$this->diskName()}.url", ''), '/');

        if ($baseUrl !== '') {
            return $baseUrl.'/'.$cleanPath;
        }

        return Storage::disk($this->diskName())->url($cleanPath);
    }

    /**
     * @throws ValidationException
     */
    public function validateAltText(?string $textoAlternativo): string
    {
        $trimmed = trim((string) $textoAlternativo);
        $min = (int) config('seteban.images.alt_text_min_length', 5);
        $max = (int) config('seteban.images.alt_text_max_length', 255);

        if ($trimmed === '') {
            throw ValidationException::withMessages([
                'texto_alternativo' => 'O texto alternativo da imagem é obrigatório.',
            ]);
        }

        $length = mb_strlen($trimmed);

        if ($length < $min) {
            throw ValidationException::withMessages([
                'texto_alternativo' => "O texto alternativo deve ter pelo menos {$min} caracteres.",
            ]);
        }

        if ($length > $max) {
            throw ValidationException::withMessages([
                'texto_alternativo' => "O texto alternativo não pode ultrapassar {$max} caracteres.",
            ]);
        }

        return $trimmed;
    }

    /**
     * Valida upload, grava original no disco `seteban` e gera versão redimensionada (≤ 1600 px).
     *
     * @throws ValidationException
     */
    public function processUploadedFile(
        UploadedFile $file,
        string $textoAlternativo,
        string $directory = 'midias',
    ): ProcessedSetebanImage {
        $this->validateAltText($textoAlternativo);

        $maxSizeKb = (int) config('seteban.images.max_size_kb', 5120);
        $fileSize = (int) ($file->getSize() ?: 0);

        if ($fileSize <= 0 || $fileSize > $maxSizeKb * 1024) {
            throw ValidationException::withMessages([
                'arquivo' => "O arquivo excede o tamanho máximo permitido de {$maxSizeKb} KB.",
            ]);
        }

        $binary = (string) $file->getContent();
        $this->validateImageBinary($binary, 'arquivo');

        $extension = $this->extensionForMime($this->detectMime($binary));
        $cleanDir = trim($directory, '/');
        $filename = Str::ulid()->toBase32().'.'.$extension;
        $originalPath = $cleanDir !== '' ? "{$cleanDir}/{$filename}" : $filename;

        $this->disk()->put($originalPath, $binary, 'public');

        return $this->processFromDisk($originalPath, 'arquivo');
    }

    /**
     * Processa uma imagem já salva no disco `seteban` (ex.: via Filament FileUpload),
     * gerando a versão WebP redimensionada até 1600 px e retornando largura/altura finais.
     *
     * @throws ValidationException
     */
    public function processFromDisk(string $originalPath, string $errorField = 'caminho_original'): ProcessedSetebanImage
    {
        $disk = $this->disk();

        if (! $disk->exists($originalPath)) {
            throw ValidationException::withMessages([
                $errorField => 'O arquivo de imagem enviado não foi encontrado no disco seteban.',
            ]);
        }

        $binary = (string) $disk->get($originalPath);
        $this->validateImageBinary($binary, $errorField);

        $this->raiseMemoryLimit();

        $maxDimension = (int) config('seteban.images.max_dimension', 1600);
        $quality = (int) config('seteban.images.webp_quality', 85);

        try {
            $image = (new ImageManager(new Driver))->read($binary);
            $image->scaleDown(width: $maxDimension, height: $maxDimension);

            $encoded = $image->toWebp(quality: $quality)->toString();
            $finalWidth = $image->width();
            $finalHeight = $image->height();
        } catch (Throwable) {
            throw ValidationException::withMessages([
                $errorField => 'Não foi possível processar a imagem enviada. Verifique se o arquivo é um JPG, PNG ou WebP válido.',
            ]);
        }

        $resizedPath = $this->resizedPathFor($originalPath);
        $disk->put($resizedPath, $encoded, 'public');

        return new ProcessedSetebanImage(
            caminho: $resizedPath,
            caminhoOriginal: $originalPath,
            largura: $finalWidth,
            altura: $finalHeight,
            mimeType: 'image/webp',
            tamanhoBytes: strlen($encoded),
            url: $this->publicUrl($resizedPath),
        );
    }

    public function resizedPathFor(string $originalPath): string
    {
        $info = pathinfo($originalPath);
        $directory = ($info['dirname'] ?? '.') === '.' ? '' : $info['dirname'].'/';
        $maxDimension = (int) config('seteban.images.max_dimension', 1600);

        return $directory.$info['filename'].'-'.$maxDimension.'.webp';
    }

    public function deleteFiles(?string $caminho, ?string $caminhoOriginal = null): void
    {
        $paths = array_values(array_unique(array_filter(
            [$caminho, $caminhoOriginal],
            fn (?string $path): bool => is_string($path) && $path !== '',
        )));

        if ($paths !== []) {
            $this->disk()->delete($paths);
        }
    }

    /**
     * @throws ValidationException
     */
    private function validateImageBinary(string $binary, string $errorField): void
    {
        if ($binary === '') {
            throw ValidationException::withMessages([
                $errorField => 'O arquivo enviado está vazio ou inválido.',
            ]);
        }

        $info = @getimagesizefromstring($binary);

        if (! is_array($info)) {
            throw ValidationException::withMessages([
                $errorField => 'O arquivo enviado não é uma imagem válida (aceitos: JPG, PNG ou WebP).',
            ]);
        }

        $mime = $info['mime'];
        /** @var list<string> $accepted */
        $accepted = config('seteban.images.accepted_mime_types', ['image/jpeg', 'image/png', 'image/webp']);

        if (! in_array($mime, $accepted, true)) {
            throw ValidationException::withMessages([
                $errorField => 'Formato de imagem não suportado. Envie JPG, PNG ou WebP.',
            ]);
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        $minWidth = (int) config('seteban.images.min_width', 400);
        $minHeight = (int) config('seteban.images.min_height', 300);

        if ($width < $minWidth || $height < $minHeight) {
            throw ValidationException::withMessages([
                $errorField => "A imagem deve ter dimensões mínimas de {$minWidth}×{$minHeight} px (recebido: {$width}×{$height} px).",
            ]);
        }
    }

    private function detectMime(string $binary): string
    {
        $info = @getimagesizefromstring($binary);

        return is_array($info) ? $info['mime'] : '';
    }

    private function extensionForMime(string $mime): string
    {
        return match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
    }

    private function raiseMemoryLimit(): void
    {
        $target = (string) config('media.memory_limit', '512M');
        $current = (string) ini_get('memory_limit');

        if ($current !== '-1' && $this->bytes($current) < $this->bytes($target)) {
            @ini_set('memory_limit', $target);
        }
    }

    private function bytes(string $value): int
    {
        $number = (int) $value;

        return match (strtoupper(substr(trim($value), -1))) {
            'G' => $number * 1024 ** 3,
            'M' => $number * 1024 ** 2,
            'K' => $number * 1024,
            default => $number,
        };
    }
}
