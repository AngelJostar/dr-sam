<?php

namespace Tests\Feature;

use App\Models\MedicalUnit;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PediatricIcuNavigationTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['dashboard', 'Operación'], 'dashboard')]
    #[TestWith(['quotes', 'Cotizaciones'], 'quotes')]
    #[TestWith(['patients', 'Pacientes'], 'patients')]
    #[TestWith(['tools', 'Herramientas'], 'tools')]
    #[TestWith(['agents', 'Centro de agentes'], 'agents')]
    public function test_empty_menus_keep_the_hospital_and_operation_layout(string $section, string $label): void
    {
        MedicalUnit::create(['name' => 'Hospital A']);
        $unit = MedicalUnit::create(['name' => 'Hospital B']);
        $user = User::create(['name' => 'Administración', 'username' => 'uci.menu', 'role' => 'superadmin', 'status' => 'active']);
        $response = $this->actingAs($user)->get(route('pediatric-icu.'.$section, ['unit' => $unit->id]))->assertOk();
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        $menu = '//main//nav'.$this->hasClass('central-menu');
        $sections = $xpath->query($menu.'/a');
        $this->assertCount(5, $sections);
        $this->assertCount(1, $xpath->query($menu.'/a[@aria-current="page"]'));
        $this->assertSame($label, $xpath->evaluate("normalize-space($menu/a[@aria-current='page'])"));
        foreach ($sections as $link) {
            parse_str((string) parse_url($link->getAttribute('href'), PHP_URL_QUERY), $query);
            $this->assertSame((string) $unit->id, $query['unit'] ?? null);
        }

        $services = $menu.'/following::nav'.$this->hasClass('icu-submenu');
        $links = $xpath->query($services.'/a');
        $this->assertCount(4, $links);
        foreach (['npt', 'nitric', 'biomed', 'lab'] as $i => $service) {
            $this->assertSame(route('pediatric-icu.dashboard', ['unit' => $unit->id, 'service' => $service]),
                $links->item($i)->getAttribute('href'));
        }

        $hero = $services.'/following::*'.$this->hasClass('hero');
        $this->assertCount(1, $xpath->query($hero.'//h1'));
        $cards = $hero.'/following::*'.$this->hasClass('cards');
        $this->assertCount(3, $xpath->query($cards.'//*'.$this->hasClass('icu-stat')));
        $tabs = $cards.'/following::nav'.$this->hasClass('icu-order-tabs');
        $this->assertCount(1, $xpath->query($tabs.'/a[@aria-current="page"]'));
        $panel = $tabs.'/following::*'.$this->hasClass('icu-order-panel');
        $this->assertCount(1, $xpath->query($panel.'//*'.$this->hasClass('icu-order-toolbar')));
        $table = $panel.'//table'.$this->hasClass('icu-orders');
        $this->assertCount(1, $xpath->query($table.'//tbody//*'.$this->hasClass('icu-orders-empty')));
    }

    private function hasClass(string $class): string
    {
        return '[contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")]';
    }
}
