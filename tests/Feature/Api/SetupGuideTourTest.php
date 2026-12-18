<?php

namespace Tests\Feature\Api;

use App\Services\Onboarding\SetupGuide;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Visite animée de la mise en route (« Montre-moi ») : chaque étape vise une entrée du menu et un élément de page par
 * leurs repères. Un menu ou un écran changé sans suivre le guide fait échouer ce test, au lieu d'une visite qui
 * pointe dans le vide.
 */
class SetupGuideTourTest extends TestCase
{
    public function test_every_step_targets_an_entry_of_the_admin_menu(): void
    {
        $layout = File::get(resource_path('js/layouts/AdminLayout.vue'));

        foreach (SetupGuide::TOUR as $key => $tour) {
            $this->assertNotEmpty($tour['hint'], "étape {$key} : bulle sans texte");
            if ($tour['menu'] === null) {
                continue;
            }
            $found = str_starts_with($tour['menu'], '/')
                ? str_contains($layout, "to: '{$tour['menu']}'")
                : str_contains($layout, "data-guide=\"menu:{$tour['menu']}\"");
            $this->assertTrue($found, "étape {$key} : l'entrée du menu {$tour['menu']} n'existe plus dans AdminLayout.vue");
        }
    }

    public function test_every_marked_element_exists_in_a_screen(): void
    {
        $sources = collect(File::allFiles(resource_path('js')))
            ->filter(fn ($f) => in_array($f->getExtension(), ['vue', 'js'], true))
            ->map(fn ($f) => $f->getContents())->implode("\n");

        foreach (SetupGuide::TOUR as $key => $tour) {
            if (! preg_match('/\[data-guide="([^"]+)"\]/', $tour['field'], $m)) {
                continue;
            }
            $mark = $m[1];
            // Blocs de réglages : repère posé par la page qui les affiche (block-<clé du bloc>)
            $found = str_starts_with($mark, 'block-')
                ? str_contains($sources, 'data-guide="`block-${key}`"') || str_contains($sources, "data-guide=\"{$mark}\"")
                : str_contains($sources, "data-guide=\"{$mark}\"");
            $this->assertTrue($found, "étape {$key} : aucun écran ne porte le repère {$mark}");
        }
    }
}
