<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ColorProfile;
use App\Services\AuditService;
use App\Services\ColorContrastService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ColorProfileController extends Controller
{
    public function create(): View
    {
        return view('admin.color-profiles.form', [
            'profile' => new ColorProfile(self::defaults()),
            'title' => __('ui.themes.new'),
        ]);
    }

    public function store(Request $request, ColorContrastService $contrast, AuditService $audit): RedirectResponse
    {
        $data = $this->validated($request, $contrast);
        $data['slug'] = $this->uniqueSlug($data['name']);
        $profile = ColorProfile::query()->create($data);
        $audit->record('color_profile.created', $request->user(), $profile);

        return redirect()->route('admin.settings.edit')->with('status', __('ui.themes.created'));
    }

    public function edit(ColorProfile $colorProfile): View
    {
        abort_if($colorProfile->is_system, 403);

        return view('admin.color-profiles.form', [
            'profile' => $colorProfile,
            'title' => __('ui.themes.edit'),
        ]);
    }

    public function update(
        Request $request,
        ColorProfile $colorProfile,
        ColorContrastService $contrast,
        AuditService $audit,
    ): RedirectResponse {
        abort_if($colorProfile->is_system, 403);
        $data = $this->validated($request, $contrast, $colorProfile);
        $colorProfile->update($data);
        $audit->record('color_profile.updated', $request->user(), $colorProfile);

        return redirect()->route('admin.settings.edit')->with('status', __('ui.themes.updated'));
    }

    public function duplicate(Request $request, ColorProfile $colorProfile, AuditService $audit): RedirectResponse
    {
        $copy = $colorProfile->replicate(['slug', 'is_system']);
        $copy->name = $colorProfile->name.' – '.__('ui.themes.copy');
        $copy->slug = $this->uniqueSlug($copy->name);
        $copy->is_system = false;
        $copy->save();
        $audit->record('color_profile.duplicated', $request->user(), $copy, ['source_id' => $colorProfile->getKey()]);

        return redirect()->route('admin.color-profiles.edit', $copy)->with('status', __('ui.themes.duplicated'));
    }

    public function destroy(Request $request, ColorProfile $colorProfile, AuditService $audit): RedirectResponse
    {
        abort_if($colorProfile->is_system, 403);
        $blue = ColorProfile::blue();
        $affected = $colorProfile->users()->count();

        DB::transaction(function () use ($colorProfile, $blue): void {
            $colorProfile->users()->update(['color_profile_id' => $blue->getKey(), 'theme' => 'blue']);
            $colorProfile->delete();
        });
        $audit->record('color_profile.deleted', $request->user(), null, [
            'profile_id' => $colorProfile->getKey(), 'name' => $colorProfile->name, 'affected_users' => $affected,
        ]);

        return redirect()->route('admin.settings.edit')
            ->with('status', __('ui.themes.deleted', ['count' => $affected]));
    }

    /** @return array<string, string> */
    private function validated(Request $request, ColorContrastService $contrast, ?ColorProfile $profile = null): array
    {
        $hex = ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('color_profiles', 'name')->ignore($profile)],
            'primary_color' => $hex, 'primary_hover_color' => $hex, 'accent_color' => $hex,
            'background_color' => $hex, 'surface_color' => $hex, 'text_color' => $hex,
            'border_color' => $hex, 'positive_color' => $hex, 'focus_color' => $hex,
        ]);
        $data = array_map(fn (string $value) => str_starts_with($value, '#') ? strtoupper($value) : $value, $data);
        $failures = $contrast->failures($data);
        if ($failures !== []) {
            throw ValidationException::withMessages(['contrast' => $failures]);
        }

        return $data;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'color-profile';
        $slug = $base;
        $suffix = 2;
        while (ColorProfile::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    /** @return array<string, string> */
    private static function defaults(): array
    {
        return [
            'primary_color' => '#075985', 'primary_hover_color' => '#0C4A6E',
            'accent_color' => '#B45309', 'background_color' => '#F1F7FB',
            'surface_color' => '#FFFFFF', 'text_color' => '#102A43',
            'border_color' => '#BFD4E1', 'positive_color' => '#287A45',
            'focus_color' => '#9A3412',
        ];
    }
}
