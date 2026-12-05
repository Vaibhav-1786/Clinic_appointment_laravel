<?php

namespace Tests\Feature\UiChanges;

use Tests\TestCase;

/**
 * Markup contract of the reusable dashboard components (resources/views/components/dash).
 * Pure view rendering: no database, no authentication. The dashboards keep their existing class names, so these
 * assertions also protect the CSS hooks and the accessibility structure the dashboards depend on.
 */
class DashComponentsTest extends TestCase
{
    public function test_hero_renders_one_h1_avatar_role_meta_and_actions_and_escapes_the_title(): void
    {
        $view = $this->blade(<<<'BLADE'
            <x-dash.hero :title="$title" role="Doctor">
                <x-slot:meta>CODE-1</x-slot:meta>
                <x-slot:actions><a class="btn btn-primary" href="/x">Go</a></x-slot:actions>
            </x-dash.hero>
        BLADE, ['title' => '<script>alert(1)</script> Asha']);

        $view->assertSee('class="cc-hero"', false)
            ->assertSee('cc-hero-avatar', false)
            ->assertSee('cc-chip cc-chip--brand', false)
            ->assertSee('CODE-1')
            ->assertSee('cc-page-actions', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; Asha', false)
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->assertSame(1, substr_count((string) $view, '<h1>'));
    }

    public function test_hero_avatar_uses_initial_prop_when_given_and_omits_empty_parts(): void
    {
        $view = $this->blade('<x-dash.hero title="Dr. Meera Shah" initial="Meera" />');

        $view->assertSee('>M</span>', false)
            ->assertDontSee('cc-hero-meta', false)
            ->assertDontSee('cc-page-actions', false);
    }

    public function test_kpis_row_modifier_classes(): void
    {
        $this->blade('<x-dash.kpis>x</x-dash.kpis>')->assertSee('class="cc-kpi-row"', false);
        $this->blade('<x-dash.kpis :cols="6">x</x-dash.kpis>')->assertSee('cc-kpi-row cc-kpi-row--6', false);
        $this->blade('<x-dash.kpis cols="3">x</x-dash.kpis>')->assertSee('cc-kpi-row cc-kpi-row--3', false);
    }

    public function test_card_links_its_heading_for_assistive_technology(): void
    {
        $view = $this->blade('<x-dash.card title="Today" id="h-today" href="/all" link-label="View all">body</x-dash.card>');

        $view->assertSee('aria-labelledby="h-today"', false)
            ->assertSee('<h2 id="h-today">Today</h2>', false)
            ->assertSee('<a class="cc-card-link" href="/all">View all</a>', false)
            ->assertSee('body');
    }

    public function test_card_generates_a_stable_heading_id_when_none_is_given_and_it_matches(): void
    {
        $html = (string) $this->blade('<x-dash.card title="Recent visits">x</x-dash.card>');

        preg_match('/aria-labelledby="([^"]+)"/', $html, $m);
        $this->assertNotEmpty($m[1] ?? null);
        $this->assertStringContainsString('<h2 id="'.$m[1].'">', $html);
    }

    public function test_card_count_link_and_attribute_merging(): void
    {
        $this->blade('<x-dash.card title="Waiting" id="h" :count="3" count-tone="warn" class="cc-no-motion">x</x-dash.card>')
            ->assertSee('cc-card cc-no-motion', false)
            ->assertSee('cc-card-count cc-card-count--warn', false)
            ->assertDontSee('cc-card-link', false);

        // no link without a label, no badge without a count (0 is a real count and is shown)
        $this->blade('<x-dash.card title="W" id="h" href="/q">x</x-dash.card>')->assertDontSee('cc-card-link', false)->assertDontSee('cc-card-count', false);
        $this->blade('<x-dash.card title="W" id="h" :count="0">x</x-dash.card>')->assertSee('cc-card-count', false);
    }

    public function test_card_without_title_has_no_header_and_no_aria_reference(): void
    {
        $this->blade('<x-dash.card>plain</x-dash.card>')
            ->assertSee('plain')
            ->assertDontSee('cc-card-head', false)
            ->assertDontSee('aria-labelledby', false);
    }

    public function test_empty_state_block_and_inline_variants(): void
    {
        $this->blade('<x-dash.empty icon="bi-inbox" title="Nothing yet">Add one</x-dash.empty>')
            ->assertSee('cc-empty-state', false)
            ->assertSee('bi bi-inbox', false)
            ->assertSee('<p class="cc-empty-title">Nothing yet</p>', false)
            ->assertSee('<p class="cc-empty-hint">Add one</p>', false);

        $this->blade('<x-dash.empty title="Nothing yet" />')->assertDontSee('cc-empty-hint', false)->assertDontSee('<i ', false);
        $this->blade('<x-dash.empty inline title="No clinics.">Find</x-dash.empty>')->assertSee('<p class="cc-empty">No clinics. Find</p>', false);
    }

    public function test_links_translate_labels_and_build_route_urls(): void
    {
        $this->blade('<x-dash.links :items="$items" />', ['items' => [['doctor.queue', 'nav.my_queue', 'bi-people'], ['notifications.index', 'nav.all_notifications', 'bi-bell']]])
            ->assertSee('cc-link-list', false)
            ->assertSee(route('doctor.queue'), false)
            ->assertSee(route('notifications.index'), false)
            ->assertSee(__('nav.my_queue'))
            ->assertSee('bi-people', false);
    }

    public function test_row_renders_link_or_plain_title_and_slots(): void
    {
        $this->blade('<ul class="cc-rows"><x-dash.row title="Asha" href="/a"><x-slot:lead><span class="cc-time">09:30</span></x-slot:lead><x-slot:meta><span class="cc-row-meta">Dr M</span></x-slot:meta><b>badge</b></x-dash.row></ul>')
            ->assertSeeInOrder(['cc-time', 'cc-row-main', '<a class="cc-row-title" href="/a">Asha</a>', 'Dr M', '<b>badge</b>'], false);

        $this->blade('<x-dash.row title="Asha" />')->assertSee('<span class="cc-row-title">Asha</span>', false)->assertDontSee('<a ', false);
    }

    public function test_row_title_is_escaped(): void
    {
        $this->blade('<x-dash.row :title="$t" />', ['t' => '<img src=x onerror=alert(1)>'])
            ->assertDontSee('<img', false)
            ->assertSee('&lt;img', false);
    }

    public function test_table_is_responsive_with_scoped_headers_and_screen_reader_only_columns(): void
    {
        $this->blade('<x-dash.table :columns="$c"><tr><td>x</td></tr></x-dash.table>', ['c' => [
            ['label' => 'When'], ['label' => 'Clinic', 'class' => 'd-none d-md-table-cell'], ['label' => 'Open', 'sr' => true], 'Plain',
        ]])
            ->assertSee('table-responsive', false)
            ->assertSee('table cc-table align-middle mb-0', false)
            ->assertSee('<th scope="col">When</th>', false)
            ->assertSee('<th scope="col" class="d-none d-md-table-cell">Clinic</th>', false)
            ->assertSee('<th scope="col"><span class="visually-hidden">Open</span></th>', false)
            ->assertSee('<th scope="col">Plain</th>', false)
            ->assertSee('<td>x</td>', false);
    }

    public function test_action_tile_is_a_real_link_with_label_hint_and_decorative_icons(): void
    {
        $this->blade('<x-dash.action href="/token" icon="bi-qr-code-scan" label="My token" hint="Today" />')
            ->assertSee('<a href="/token" class="cc-action">', false)
            ->assertSee('<span class="cc-action-label">My token</span>', false)
            ->assertSee('<span class="cc-action-hint">Today</span>', false)
            ->assertSee('aria-hidden="true"', false)
            ->assertDontSee('cc-kpi', false);
    }
}
