<?php

namespace App\Livewire\ActivityLog;

/**
 * Paket logger menulis legenda grafiknya langsung dalam Bahasa Inggris; ganti dengan
 * Bahasa Indonesia tanpa mengubah datanya.
 */
trait TranslatesDatasetLabel
{
    abstract protected function datasetLabel(): string;

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $data = parent::getData();
        $data['datasets'][0]['label'] = $this->datasetLabel();

        return $data;
    }
}
