<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveUserRequest;
use App\Models\ChangeLog;
use App\Models\Province;
use App\Models\Role;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Gebruikersbeheer door de beheerder (UC-34 t/m UC-37).
 */
class UserController extends Controller
{
    public function __construct(private UserService $users) {}

    /**
     * Alle gebruikers, zoeken op naam of e-mail en filteren op rol, 2FA en status. Route: GET /beheer/gebruikers.
     */
    public function index(Request $request): View
    {
        $users = User::query()
            ->with('role')
            ->when($request->string('q')->trim()->toString(), fn ($query, $term) => $query->where(
                fn ($query) => $query->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")
            ))
            ->when($request->integer('role'), fn ($query, $roleId) => $query->where('role_id', $roleId))
            // onbekende of lege waarden filteren niet
            ->when($request->query('two_factor') === 'yes', fn ($query) => $query->whereNotNull('two_factor_confirmed_at'))
            ->when($request->query('two_factor') === 'no', fn ($query) => $query->whereNull('two_factor_confirmed_at'))
            ->when($request->query('status') === 'active', fn ($query) => $query->where('is_active', true))
            ->when($request->query('status') === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', ['users' => $users, 'roles' => Role::orderBy('id')->get()]);
    }

    /**
     * Eén gebruiker met zijn wijzigingshistorie. Route: GET /beheer/gebruikers/{user}.
     */
    public function show(User $user): View
    {
        return view('admin.users.show', [
            'user' => $user->load('role', 'province'),
            'history' => ChangeLog::query()->with('user')->where('subject_type', 'user')->where('subject_id', $user->id)->latest('id')->get(),
            // role_id en province_id staan als nummer in het log; de pagina toont de namen
            'names' => [
                'role_id' => Role::all()->mapWithKeys(fn (Role $role) => [$role->id => $role->label()]),
                'province_id' => Province::pluck('name', 'id'),
            ],
        ]);
    }

    /**
     * Leeg formulier. Route: GET /beheer/gebruikers/nieuw.
     */
    public function create(): View
    {
        return view('admin.users.form', ['user' => new User, ...$this->formData()]);
    }

    /**
     * Maakt het account en mailt de uitnodiging. Route: POST /beheer/gebruikers.
     */
    public function store(SaveUserRequest $request): RedirectResponse
    {
        $user = $this->users->create($request->validated());

        return redirect()->route('admin.users.show', $user)
            ->with('flash', "Het account is aangemaakt. Een uitnodiging met een tijdelijk wachtwoord is gemaild naar {$user->email}.");
    }

    /**
     * Ingevuld formulier. Route: GET /beheer/gebruikers/{user}/bewerken.
     */
    public function edit(User $user): View
    {
        return view('admin.users.form', ['user' => $user->load('role'), ...$this->formData()]);
    }

    /**
     * Slaat de wijzigingen op. Route: PUT /beheer/gebruikers/{user}.
     */
    public function update(SaveUserRequest $request, User $user): RedirectResponse
    {
        $this->users->update($user, $request->validated(), $request->user());

        return redirect()->route('admin.users.show', $user)->with('flash', 'De gegevens zijn opgeslagen.');
    }

    /**
     * Reset de 2FA, bijvoorbeeld bij een kwijte telefoon. Route: POST /beheer/gebruikers/{user}/2fa-reset.
     */
    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        $this->users->resetTwoFactor($user, $request->user());

        return redirect()->route('admin.users.show', $user)
            ->with('flash', "2FA is gereset. {$user->name} koppelt opnieuw bij de volgende login.");
    }

    /**
     * Bevestigingsvraag (UC-37). Route: GET /beheer/gebruikers/{user}/deactiveren.
     */
    public function confirmDeactivate(User $user): View
    {
        return view('admin.users.deactivate', ['user' => $user->load('role')]);
    }

    /**
     * Deactiveert het account. Route: POST /beheer/gebruikers/{user}/deactiveren.
     */
    public function deactivate(Request $request, User $user): RedirectResponse
    {
        $this->users->deactivate($user, $request->user());

        return redirect()->route('admin.users.show', $user)->with('flash', "{$user->name} is gedeactiveerd en kan niet meer inloggen.");
    }

    /**
     * Activeert het account weer. Route: POST /beheer/gebruikers/{user}/activeren.
     */
    public function activate(Request $request, User $user): RedirectResponse
    {
        $this->users->activate($user, $request->user());

        return redirect()->route('admin.users.show', $user)->with('flash', "{$user->name} is geactiveerd en kan weer inloggen.");
    }

    /**
     * Keuzelijsten (rollen en provincies) voor het formulier.
     *
     * @return array{roles: Collection<int, Role>, provinces: Collection<int, Province>}
     */
    private function formData(): array
    {
        return ['roles' => Role::orderBy('id')->get(), 'provinces' => Province::orderBy('name')->get()];
    }
}
