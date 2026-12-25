<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\ChooseAccountRequest;
use App\Http\Requests\Portal\PasswordLoginRequest;
use App\Http\Requests\Portal\SendCodeRequest;
use App\Http\Requests\Portal\VerifyCodeRequest;
use App\Models\Customer;
use App\Support\OneTimeCode;
use App\Support\StaffVisit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Customers sign in with the mobile number or email on their account, and the
 * password they set in the portal or a code sent to that phone or inbox: the only
 * way in the first time and after forgetting the password. The pages say the same whether or
 * not the number or email is ours, so they cannot be used to find out who is a customer.
 * One person may have several connections.
 */
class LoginController extends Controller
{
    /** Wrong passwords per number or email in 15 minutes. A code still works after that. */
    private const TRIES = 5;

    public function __construct(private OneTimeCode $codes) {}

    public function create(): Response
    {
        return Inertia::render('portal/auth/Login');
    }

    public function ask(): Response
    {
        return Inertia::render('portal/auth/AskCode');
    }

    public function send(SendCodeRequest $request): RedirectResponse
    {
        $login = $request->login();
        $this->codes->send("login:{$login}", Customer::query()->signsInAs($login)->first(), 'login', $request->byEmail());
        $request->session()->put('portal.login', $login);

        return to_route('portal.code');
    }

    public function code(Request $request): Response|RedirectResponse
    {
        $login = $request->session()->get('portal.login');

        if (! is_string($login)) {
            return to_route('portal.login.ask');
        }

        $email = str_contains($login, '@');

        return Inertia::render('portal/auth/Code', [
            'email' => $email ? $login : null,
            'ending' => $email ? null : substr($login, -4),
            'minutes' => OneTimeCode::MINUTES,
        ]);
    }

    public function verify(VerifyCodeRequest $request): RedirectResponse
    {
        $login = (string) $request->session()->get('portal.login');
        $ids = $login !== '' && $this->codes->check("login:{$login}", $request->string('code')->toString())
            ? array_values(Customer::query()->signsInAs($login)->pluck('id')->all())
            : [];

        if ($ids === []) {
            throw ValidationException::withMessages(['code' => __('This code is wrong or has expired.')]);
        }

        $request->session()->forget('portal.login');

        return $this->enter($request, $ids);
    }

    public function attempt(PasswordLoginRequest $request): RedirectResponse
    {
        $login = $request->login();
        $password = $request->string('password')->toString();
        $limit = "portal-password:{$login}";

        // Counted before the check, so guesses sent at the same moment count too.
        if (RateLimiter::hit($limit, 15 * 60) > self::TRIES) {
            throw ValidationException::withMessages(['password' => __('Too many wrong tries. Sign in with a code, or try again in :minutes minutes.', [
                'minutes' => max(1, (int) ceil(RateLimiter::availableIn($limit) / 60)),
            ])]);
        }

        $hashes = Customer::query()->signsInAs($login)->whereNotNull('password')->pluck('password', 'id');
        $right = $hashes->unique()->filter(fn (string $hash) => Hash::check($password, $hash));

        // Without a password to check, spend the same time, so the wait does not tell who has one.
        if ($hashes->isEmpty()) {
            Hash::make($password);
        }

        $ids = array_values($hashes->intersect($right)->keys()->all());

        if ($ids === []) {
            throw ValidationException::withMessages(['password' => __('The mobile number, email or password is wrong. No password yet? Sign in with a code.')]);
        }

        RateLimiter::clear($limit);

        return $this->enter($request, $ids);
    }

    public function choices(Request $request): Response|RedirectResponse
    {
        $ids = $request->session()->get('portal.choices');

        if (! is_array($ids)) {
            return to_route('portal.login');
        }

        return Inertia::render('portal/auth/Choose', [
            'accounts' => Customer::query()->with('package')->whereKey($ids)->orderBy('code')->get()->map(fn (Customer $customer) => [
                'id' => $customer->id,
                'code' => $customer->code,
                'package' => $customer->package->name,
                'address' => $customer->address,
            ]),
        ]);
    }

    public function choose(ChooseAccountRequest $request): RedirectResponse
    {
        return $this->signIn($request, $request->integer('customer'));
    }

    /** Signs the customer out only: a staff member signed in on the same browser stays in, and goes back to the console after a visit. */
    public function destroy(Request $request, #[CurrentUser('customer')] Customer $customer): SymfonyResponse
    {
        $visiting = StaffVisit::isOn();
        Auth::guard('customer')->logout();
        $request->session()->forget(['portal.login', 'portal.choices', StaffVisit::KEY]);
        // A new session: a request still running would write the old one back, customer and all.
        $request->session()->regenerate(true);

        return $visiting ? Inertia::location(route('admin.customers.show', $customer)) : to_route('portal.login');
    }

    /**
     * Signs in, or asks which one when they have several connections.
     *
     * @param  non-empty-list<int>  $ids  the connections this person has proved are theirs
     */
    private function enter(Request $request, array $ids): RedirectResponse
    {
        if (count($ids) === 1) {
            return $this->signIn($request, $ids[0]);
        }

        $request->session()->put('portal.choices', $ids);

        return to_route('portal.choose');
    }

    private function signIn(Request $request, int $id): RedirectResponse
    {
        Auth::guard('customer')->loginUsingId($id);
        // The password hash is kept by auth.session; one from an earlier account would sign this one out.
        $request->session()->forget(['portal.choices', 'password_hash_customer', StaffVisit::KEY]);
        $request->session()->regenerate();

        // Back to the portal page they first asked for; never to a staff page.
        $intended = (string) $request->session()->pull('url.intended');

        return redirect(str_starts_with($intended, route('portal.home')) ? $intended : route('portal.home'));
    }
}
