<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\ChooseAccountRequest;
use App\Http\Requests\Portal\SendCodeRequest;
use App\Http\Requests\Portal\VerifyCodeRequest;
use App\Models\Customer;
use App\Support\SmsCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customers sign in with the mobile number on their account and a code sent to
 * it. The pages say the same whether or not the number is ours, so they cannot
 * be used to find out who is a customer. One phone may have several connections.
 */
class LoginController extends Controller
{
    public function __construct(private SmsCode $codes) {}

    public function create(): Response
    {
        return Inertia::render('portal/auth/Login');
    }

    public function send(SendCodeRequest $request): RedirectResponse
    {
        $phone = $request->phone();
        $this->codes->send("login:{$phone}", $this->onPhone($phone)->first(), 'phone');
        $request->session()->put('portal.phone', $phone);

        return to_route('portal.code');
    }

    public function code(Request $request): Response|RedirectResponse
    {
        $phone = $request->session()->get('portal.phone');

        if (! is_string($phone)) {
            return to_route('portal.login');
        }

        return Inertia::render('portal/auth/Code', ['ending' => substr($phone, -4), 'minutes' => SmsCode::MINUTES]);
    }

    public function verify(VerifyCodeRequest $request): RedirectResponse
    {
        $phone = (string) $request->session()->get('portal.phone');
        $ids = $phone !== '' && $this->codes->check("login:{$phone}", $request->string('code')->toString())
            ? $this->onPhone($phone)->pluck('id')->all()
            : [];

        if ($ids === []) {
            throw ValidationException::withMessages(['code' => __('This code is wrong or has expired.')]);
        }

        $request->session()->forget('portal.phone');

        if (count($ids) === 1) {
            return $this->signIn($request, $ids[0]);
        }

        $request->session()->put('portal.choices', $ids);

        return to_route('portal.choose');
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

    /** Signs the customer out only: a staff member signed in on the same browser stays in. */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->forget(['portal.phone', 'portal.choices']);
        $request->session()->regenerateToken();

        return to_route('portal.login');
    }

    private function signIn(Request $request, int $id): RedirectResponse
    {
        Auth::guard('customer')->loginUsingId($id);
        $request->session()->forget('portal.choices');
        $request->session()->regenerate();

        // Back to the portal page they first asked for; never to a staff page.
        $intended = (string) $request->session()->pull('url.intended');

        return redirect(str_starts_with($intended, route('portal.home')) ? $intended : route('portal.home'));
    }

    /**
     * Matched on the last 10 digits, with or without +88.
     *
     * @return Builder<Customer>
     */
    private function onPhone(string $phone)
    {
        return Customer::query()->where('phone', 'like', '%'.$phone);
    }
}
