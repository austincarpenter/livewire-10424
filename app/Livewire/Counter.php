<?php

namespace App\Livewire;

use Livewire\Component;

class Counter extends Component
{
    public int $count = 0;

    public function increment(): void
    {
        $this->count++;
    }

    public function render()
    {
        return <<<'HTML'
        <div>
            <h1>{{ $count }}</h1>
            <button wire:click="increment">+</button>
        </div>
        HTML;
    }
}
