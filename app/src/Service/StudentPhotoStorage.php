<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class StudentPhotoStorage
{
    private string $directory;
    public function __construct(#[Autowire('%kernel.project_dir%')] string $projectDir) { $this->directory = $projectDir.'/storage/student-photos'; }

    public function store(UploadedFile $file): string
    {
        $extension = match ($file->getMimeType()) { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => throw new \InvalidArgumentException('Дозволені формати: JPG, PNG або WebP.') };
        if ($file->getSize() > 4 * 1024 * 1024) throw new \InvalidArgumentException('Розмір фото не повинен перевищувати 4 МБ.');
        $name = bin2hex(random_bytes(20)).'.'.$extension;
        $file->move($this->directory, $name);

        return $name;
    }

    public function path(?string $name): ?string
    {
        if (!$name || !preg_match('/^[a-f0-9]{40}\.(jpg|png|webp)$/D', $name)) return null;
        $path = $this->directory.'/'.$name;

        return is_file($path) ? $path : null;
    }

    public function remove(?string $name): void { if ($path = $this->path($name)) unlink($path); }
}
