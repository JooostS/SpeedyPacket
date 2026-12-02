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
 * Gebruikersbeheer door de beheerder (S-21, UC-34 t/m UC-37).
 */
class UserController extends Controller
{
    public function __construct(private UserService $users) {}

    /**
     * Alle gebruikers, te zoeken op naam of e-mailadres en te filteren op rol (UC-34).
     * Gebruikt door: route GET /beheer/gebruikers (admin.users.index), view admin/users/index.
     */
    public function index(Request $request): View
    {
        $users = User::query()
            ->with('role')
            ->when($request->string('q')->trim()->toString(), fn ($query, $term) => $query->where(
                fn ($query) => $query->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")
            ))
            ->when($request->integer('role'), fn ($query, $roleId) => $query->where('role_id', $roleId))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', ['users' => $users, 'roles' => Role::orderBy('id')->get()]);
    }

    /**
     * De gegevens van één gebruiker met zijn wijzigingshistorie uit het ChangeLog.
     * Gebruikt door: route GET /beheer/gebruikers/{user} (admin.users.show), view admin/users/show.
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
     * Leeg formulier voor een nieuwe gebruiker (UC-35). Gebruikt door: route GET /beheer/gebruikers/nieuw.
     */
    public function create(): View
    {
        return view('admin.users.form', ['user' => new User, ...$this->formData()]);
    }

    /**
     * Maakt het account via UserService::create; de gebruiker krijgt een uitnodiging per e-mail.
     * Gebruikt door: route POST /beheer/gebruikers (admin.users.store).
     */
    public function store(SaveUserRequest $request): RedirectResponse
    {
        $user = $this->users->create($request->validated());

        return redirect()->route('admin.users.show', $user)
            ->with('flash', "Het account is aangemaakt. Een uitnodiging met een tijdelijk wachtwoord is gemaild naar {$user->email}.");
    }

    /**
     * Hetzelfde formulier als create(), maar ingevuld met de gegevens van de gebruiker (UC-36).
     * Gebruikt door: route GET /beheer/gebruikers/{user}/bewerken (admin.users.edit), view admin/users/form.
     */
    public function edit(User $user): View
    {
        return view('admin.users.form', ['user' => $user->load('role'), ...$this->formData()]);
    }

    /**
     * Slaat de wijzigingen op via UserService::update. Gebruikt door: route PUT /beheer/gebruikers/{user}.
     */
    public function update(SaveUserRequest $request, User $user): RedirectResponse
    {
        $this->users->update($user, $request->validated(), $request->user());

        return redirect()->route('admin.users.show', $user)->with('flash', 'De gegevens zijn opgeslagen.');
    }

    /**
     * Wist de 2FA van een gebruiker, bijvoorbeeld bij een kwijte telefoon. Gebruikt door: route POST
     * /beheer/gebruikers/{user}/2fa-reset (admin.users.two-factor-reset).
     */
    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        $this->users->resetTwoFactor($user, $request->user());

        return redirect()->route('admin.users.show', $user)
            ->with('flash', "2FA is gereset. {$user->name} koppelt opnieuw bij de volgende login.");
    }

    /**
     * De bevestigingsvraag voor het deactiveren (UC-37 stap 1).
     * Gebruikt door: route GET /beheer/gebruikers/{user}/deactiveren (admin.users.deactivate).
     */
    public function confirmDeactivate(User $user): View
    {
        return view('admin.users.deactivate', ['user' => $user->load('role')]);
    }

    /**
     * Deactiveert het account via UserService::deactivate. Gebruikt door: route POST
     * /beheer/gebruikers/{user}/deactiveren (admin.users.deactivate.store).
     */
    public function deactivate(Request $request, User $user): RedirectResponse
    {
        $this->users->deactivate($user, $request->user());

        return redirect()->route('admin.users.show', $user)->with('flash', "{$user->name} is gedeactiveerd en kan niet meer inloggen.");
    }

    /**
     * De keuzelijsten (rollen en provincies) voor het gebruikersformulier. Gebruikt door: create() en edit().
     *
     * @return array{roles: Collection<int, Role>, provinces: Collection<int, Province>}
     */
    private function formData(): array
    {
        return ['roles' => Role::orderBy('id')->get(), 'provinces' => Province::orderBy('name')->get()];
    }
}
