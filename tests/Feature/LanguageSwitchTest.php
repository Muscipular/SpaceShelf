<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\App;
use OGame\Http\Middleware\Locale;
use OGame\Models\User;
use Tests\IsolatedAccountTestCase;

/**
 * Verify language switching supports French and persists the selection.
 */
class LanguageSwitchTest extends IsolatedAccountTestCase
{
    /**
     * French must be registered as a supported application locale.
     */
    public function testFrenchIsSupportedLocale(): void
    {
        $this->assertContains('fr', Locale::SUPPORTED_LOCALES);
    }

    public function testSimplifiedChinesePreferenceSurvivesAFreshSession(): void
    {
        $this->get(route('language.switch', ['lang' => 'zh-CN']))->assertRedirect();
        $user = User::findOrFail($this->currentUserId);
        $this->assertSame('zh-CN', $user->lang);

        session()->invalidate();
        App::setLocale('en');
        $this->actingAs($user)->get('/overview')
            ->assertOk()
            ->assertSee('<html lang="zh-CN">', false)
            ->assertSee('简体中文');
        $this->assertSame('登录', __('t_external.login.btn'));
    }

    /**
     * Switching language updates session, user preference, and French translations.
     */
    public function testSwitchToFrenchPersistsPreference(): void
    {
        $response = $this->get(route('language.switch', ['lang' => 'fr']));
        $response->assertRedirect();

        $this->assertSame('fr', session('locale'));

        $user = User::findOrFail($this->currentUserId);
        $this->assertSame('fr', $user->lang);

        App::setLocale('fr');
        $this->assertSame('Se connecter', __('t_external.login.btn'));
        $this->assertSame('Vue générale', __('t_overview.overview'));
    }

    /**
     * Ingame layout exposes a French language switcher link.
     */
    public function testIngameLayoutShowsFrenchSwitcher(): void
    {
        $response = $this->get('/overview');
        $response->assertStatus(200);
        $response->assertSee(route('language.switch', ['lang' => 'fr']), false);
        $response->assertSee('>FR</a>', false);
    }
}
