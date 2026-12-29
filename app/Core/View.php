<?php

declare(strict_types=1);

namespace App\Core;

final class View
{
    /**
     * @param array<string, mixed>|\Closure(): array<string, mixed> $shared Data for all views, e.g. $site.
     *        The closure runs at render time, so flash messages are not lost on a redirect.
     */
    public function __construct(
        private readonly string $path,
        private readonly array|\Closure $shared = [],
    ) {
    }

    /**
     * Renders a view inside a layout. View names always come from code, never from user input.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $view, array $data = [], string $layout = 'app'): string
    {
        $data += $this->shared instanceof \Closure ? ($this->shared)() : $this->shared;
        $data['content'] = $this->capture($view, $data);

        return $this->capture('layouts/' . $layout, $data);
    }

    /** @param array<string, mixed> $data */
    private function capture(string $__view, array $data): string
    {
        $level = ob_get_level();
        ob_start();

        try {
            extract($data, EXTR_SKIP);
            require $this->path . '/' . $__view . '.php';

            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            throw $e;
        }
    }
}
