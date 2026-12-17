<?php

namespace App\Http\Controllers;

use App\Models\Gig;
use App\Models\User;
use App\Models\Service;
use App\Models\Promotion;
use App\Models\Category;
use App\Models\Subcategory;
use App\Models\ChatRoom;
use App\Models\UserProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Validation\Rule;
use Stripe\Stripe;
use Stripe\Customer;
use Stripe\PaymentMethod;

class HomeController extends Controller
{
    /**
     * Build dummy testimonials from real categories/subcategories (no DB testimonials needed).
     */
    private function getDummyTestimonials(int $count = 3, bool $includeTabMeta = false)
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->with([
                'subcategories' => function ($query) {
                    $query->where('is_active', true)
                        ->orderByRaw('COALESCE(display_order, 999999), id');
                }
            ])
            ->orderByRaw('COALESCE(display_order, 999999), id')
            ->take(max(1, $count))
            ->get();

        $seedNames = [
            ['name' => 'Marco R.', 'role' => 'Customer'],
            ['name' => 'Sara L.', 'role' => 'Customer'],
            ['name' => 'Giulia P.', 'role' => 'Customer'],
            ['name' => 'Luca M.', 'role' => 'Customer'],
            ['name' => 'Alessia C.', 'role' => 'Customer'],
        ];
        $seedAvatars = [
            'web/images/testimonials/1.jpg',
            'web/images/testimonials/2.jpg',
            'web/images/testimonials/3.jpg',
            'web/images/testimonials/testi-4.png',
            'web/images/testimonials/testi-5.png',
        ];
        $seedTitles = [
            'Great Experience',
            'Highly Recommended',
            'Perfect Match',
            'Fast & Easy',
            'Excellent Service',
        ];

        $testimonials = collect();

        foreach ($categories as $i => $category) {
            $topSubcats = $category->subcategories->take(3)->pluck('name')->filter()->values();
            $subcatsText = $topSubcats->isNotEmpty()
                ? $topSubcats->implode(', ')
                : 'servizi specializzati';

            $item = [
                'title' => $seedTitles[$i] ?? 'Great Experience',
                'name' => $seedNames[$i]['name'] ?? 'Customer',
                'role' => $seedNames[$i]['role'] ?? 'Customer',
                'avatar' => $seedAvatars[$i] ?? $seedAvatars[0],
                'text' => sprintf(
                    '“Ho trovato rapidamente il professionista giusto nella categoria %s. Tra %s, la scelta è stata semplice: profili chiari, comunicazione veloce e servizio davvero professionale. Consigliatissimo.”',
                    $category->name,
                    $subcatsText
                ),
            ];

            if ($includeTabMeta) {
                $item['id'] = 'testimonial-' . $i;
                $item['active'] = $i === 0;
            }

            $testimonials->push($item);
        }

        // Pad with generic but realistic testimonials if fewer categories exist
        while ($testimonials->count() < $count) {
            $i = $testimonials->count();

            $item = [
                'title' => $seedTitles[$i] ?? 'Great Experience',
                'name' => $seedNames[$i]['name'] ?? 'Customer',
                'role' => $seedNames[$i]['role'] ?? 'Customer',
                'avatar' => $seedAvatars[$i] ?? $seedAvatars[0],
                'text' => '“Piattaforma comoda e affidabile: ho confrontato più profili, letto le recensioni e prenotato in pochi minuti. Esperienza ottima dall’inizio alla fine.”',
            ];

            if ($includeTabMeta) {
                $item['id'] = 'testimonial-' . $i;
                $item['active'] = $i === 0 && $testimonials->isEmpty();
            }

            $testimonials->push($item);
        }

        return $testimonials->take($count)->values();
    }

    public function index(){

        // Get categories with professionals who have active services in that category
        $categories = Category::where('categories.is_active', true)
            ->with([
                'subcategories' => function($query) {
                    $query->where('is_active', true);
                }
            ])
            ->get()
            ->map(function($category) {
                // Get professionals who have active services in this category
                $professionals = User::where('user_type', 3)
                    ->whereHas('services', function($query) use ($category) {
                        $query->where('is_active', true)
                              ->where('category_id', $category->id);
                    })
                    ->with([
                        'profile',
                        'services' => function($query) use ($category) {
                            $query->where('is_active', true)
                                  ->where('category_id', $category->id)
                                  ->with('subcategory');
                        }
                    ])
                    ->take(8)
                    ->get()
                    ->map(function($professional) {
                        // Calculate price range for this professional's services
                        $prices = $professional->services->pluck('price');
                        $professional->min_price = $prices->min();
                        $professional->max_price = $prices->max();
                        $professional->first_service = $professional->services->first();
                        return $professional;
                    });
                
                $category->professionals = $professionals;
                return $category;
            });

        // All active subcategories for the carousel. Do not require an attached
        // service — that left a single item which Owl cloned into identical slides.
        $subcategories = Subcategory::withCount([
            'services' => function ($query) {
                $query->where('is_active', true);
            }
        ])
        ->where('is_active', true)
        ->orderBy('display_order')
        ->orderBy('name')
        ->get();

        $testimonials = $this->getDummyTestimonials(4);

        // Note: Impressions are NOT tracked here because only professional cards are shown,
        // not individual services. Impressions are tracked when services are explicitly displayed
        // (e.g., on the professional profile page).

        return view('web.index', compact('categories', 'subcategories', 'testimonials'));
    }
    public function search(Request $request)
    {
        $query = $request->input('search');
        $category_id = $request->input('category_id');

        // Search for professionals based on service titles or subcategories
        $professionals = User::where('user_type', 3)
            ->whereHas('services', function($q) use ($query, $category_id) {
                $q->where('is_active', true);
                
                // Search by service title or subcategory name
                $q->where(function($subQuery) use ($query) {
                    $subQuery->where('title', 'like', "%{$query}%")
                             ->orWhereHas('subcategory', function($sq) use ($query) {
                                 $sq->where('name', 'like', "%{$query}%");
                             });
                });
                
                // Filter by category if provided
                if (filter_var($category_id, FILTER_VALIDATE_INT) !== false) {
                    $q->where('category_id', $category_id);
                }
            })
            ->with([
                'profile',
                'services' => function($q) use ($query, $category_id) {
                    $q->where('is_active', true)
                      ->with('subcategory');
                    
                    if (filter_var($category_id, FILTER_VALIDATE_INT) !== false) {
                        $q->where('category_id', $category_id);
                    }
                }
            ])
            ->get()
            ->map(function($professional) {
                // Calculate price range
                $prices = $professional->services->pluck('price');
                $professional->min_price = $prices->min();
                $professional->max_price = $prices->max();
                $professional->first_service = $professional->services->first();
                return $professional;
            });
        
        // Note: Impressions are NOT tracked here because only professional cards are shown,
        // not individual services. Impressions are tracked when services are explicitly displayed
        // (e.g., on the professional profile page).
            
        return view('web.search', compact('professionals', 'query'));
    }

    public function gigShow($slug)
    {
        $gig = Gig::with([
                'user.profile',
                'user.followers',
                'user.following',
                'packages',
                'images',
                'reviews' => function($query) {
                    $query->with('user.profile')
                        ->recent()
                        ->limit(5);
                },
            ])
            ->withCount(['saves', 'shares', 'reviews'])
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        // Check if current user saved this gig
        $isSaved = auth()->check() ? $gig->isSavedByUser(auth()->id()) : false;

        // Get related gigs with their stats
        $relatedGigs = Gig::with(['user.profile', 'images'])
            ->withCount(['reviews', 'saves'])
            ->where('subcategory_id', $gig->subcategory_id)
            ->where('id', '!=', $gig->id)
            ->where('is_active', true)
            ->latest()
            ->take(4)
            ->get();

        // Increment impressions count
        $gig->increment('impressions');

        // Calculate review statistics
        $reviewStats = [
            'average' => $gig->reviews()->avg('rating') ?? 0,
            'total' => $gig->reviews_count,
            'breakdown' => $this->getReviewBreakdown($gig),
        ];

        return view('web.gigi-show', compact('gig', 'relatedGigs', 'isSaved', 'reviewStats'));
    }

    /**
     * Get review rating breakdown
     */
    private function getReviewBreakdown($gig)
    {
        $breakdown = [];
        for ($i = 5; $i >= 1; $i--) {
            $breakdown[$i] = $gig->reviews()->where('rating', $i)->count();
        }
        return $breakdown;
    }

    /**
     * Track impressions for promoted services
     */
    private function trackPromotedServiceImpressions($services)
    {
        foreach ($services as $service) {
            $promotion = Promotion::where('service_id', $service->id)
                ->where('is_active', true)
                ->first();
            
            if ($promotion) {
                $promotion->increment('impressions');
            }
        }
    }

    public function contact(){
        return view('web.contact');
    }

    public function about(){
        $testimonials = $this->getDummyTestimonials(3, true);

        return view('web.about', compact('testimonials'));
    }
    public function term_of_services(){
        return view('web.term_of_services');
    }
    public function privacy_policy(){
        return view('web.privacy_policy');
    }

    public function login(Request $request)
    {
        $intended = $request->query('intended');
        if (is_string($intended) && $intended !== '') {
            if (str_starts_with($intended, '/') && ! str_starts_with($intended, '//') && ! str_contains($intended, '..')) {
                $request->session()->put('url.intended', url($intended));
            } else {
                $appUrl = rtrim((string) config('app.url'), '/');
                if ($appUrl !== '' && (str_starts_with($intended, $appUrl.'/') || $intended === $appUrl)) {
                    $path = parse_url($intended, PHP_URL_PATH) ?? '';
                    if ($path === '' || ! str_contains($path, '..')) {
                        $request->session()->put('url.intended', $intended);
                    }
                }
            }
        }

        return view('web.login');
    }

    public function register(){
        return view('web.register');
    }

    public function services(Request $request, $categoryId = null, $subcategoryId = null)
    {
        $city = $request->get('city');
        $minPrice = $request->get('min_price');
        $maxPrice = $request->get('max_price');

        // Get categories with professionals who have active services
        $categories = Category::where('categories.is_active', true)
            ->with(['subcategories' => function($query) {
                $query->where('is_active', true);
            }])
            ->get()
            ->map(function($category) use ($minPrice, $maxPrice, $city, $categoryId, $subcategoryId) {
                // Get professionals who have active services in this category
                $professionalsQuery = User::where('user_type', 3)
                    ->whereHas('services', function($query) use ($category, $minPrice, $maxPrice, $subcategoryId) {
                        $query->where('is_active', true)
                              ->where('category_id', $category->id);
                        
                        // Apply price range filter
                        if ($minPrice !== null && $minPrice !== '') {
                            $query->where('price', '>=', $minPrice);
                        }
                        if ($maxPrice !== null && $maxPrice !== '') {
                            $query->where('price', '<=', $maxPrice);
                        }
                        
                        // Filter by subcategory if provided
                        if ($subcategoryId) {
                            $query->where('sub_category_id', $subcategoryId);
                        }
                    })
                    ->with([
                        'profile',
                        'services' => function($query) use ($category, $subcategoryId) {
                            $query->where('is_active', true)
                                  ->where('category_id', $category->id)
                                  ->with('subcategory');
                            
                            if ($subcategoryId) {
                                $query->where('sub_category_id', $subcategoryId);
                            }
                        }
                    ])
                    // Restrict location filter to Italy only
                    ->whereHas('profile', function($query) {
                        $query->whereIn(DB::raw('LOWER(TRIM(country))'), ['italy', 'italia']);
                    });

                // Filter by city if provided
                if ($city) {
                    $professionalsQuery->whereHas('profile', function($query) use ($city) {
                        $query->where('city', $city);
                    });
                }
                
                $professionals = $professionalsQuery->get()
                    ->map(function($professional) {
                        // Calculate price range for this professional's services
                        $prices = $professional->services->pluck('price');
                        $professional->min_price = $prices->min();
                        $professional->max_price = $prices->max();
                        $professional->first_service = $professional->services->first();
                        return $professional;
                    });
                
                $category->professionals = $professionals;
                return $category;
            });

        // Collect all Italian cities from professionals
        $cities = $categories->flatMap(function ($category) {
            return $category->professionals->map(function ($professional) {
                return $professional->profile->city ?? null;
            });
        })->filter();

        // Get unique city list for the filter
        $finalCities = $cities->unique()->sort()->values()->toArray();
        
        // Get price range for the filter from services
        $priceRange = \App\Models\Service::where('is_active', true)
            ->selectRaw('MIN(price) as min_price, MAX(price) as max_price')
            ->first();
        
        // Note: Impressions are NOT tracked here because only professional cards are shown,
        // not individual services. Impressions are tracked when services are explicitly displayed
        // (e.g., on the professional profile page).
        
        return view('web.services', compact('categories', 'categoryId', 'subcategoryId', 'finalCities', 'priceRange', 'minPrice', 'maxPrice', 'city'));
    }

    public function registerProcess(Request $request)
    {
        try {
            // Get user type from hidden field (2 = Customer, 3 = Professional/Seller)
            $userType = $request->input('user_type', 2);

            // Base validation rules for all users
            $rules = [
                'name' => 'required|string|max:255',
                'surname' => 'required|string|max:255',
                'username' => 'required|string|max:255|unique:users,username',
                'email' => 'required|email|max:255|unique:users,email',
                'password' => 'required|string|min:6|confirmed',
                'country' => 'required|string|max:255',
                'city' => 'required|string|max:255',
                'privacy_consent' => 'required|accepted',
            ];

            // Add conditional validation based on user type
            if ($userType == 2) {
                // Customer specific fields
                $rules['date_of_birth'] = 'required|date|before:today';
                $rules['cap'] = 'required|string|max:10';
            } elseif ($userType == 3) {
                // Professional/Seller specific fields
                $rules['business_name'] = 'nullable|string|max:255';
                $rules['address'] = 'nullable|string|max:500';
                $rules['cap'] = 'required|string|max:10';
                $rules['category_id'] = [
                    'required',
                    Rule::exists('categories', 'id')->where(fn ($query) => $query->where('is_active', true)),
                ];
                $belongsToSelectedCategory = function () use ($request) {
                    return Rule::exists('subcategories', 'id')->where(function ($query) use ($request) {
                        $query->where('is_active', true)
                            ->where('category_id', $request->input('category_id'));
                    });
                };
                $rules['subcategory_1'] = ['required', $belongsToSelectedCategory()];
                $rules['subcategory_2'] = ['nullable', 'different:subcategory_1', $belongsToSelectedCategory()];
                $rules['subcategory_3'] = ['nullable', 'different:subcategory_1', 'different:subcategory_2', $belongsToSelectedCategory()];
            }

            $messages = [
                'category_id.required' => __('web.register.validation.category_required'),
                'category_id.exists' => __('web.register.validation.category_invalid'),
                'subcategory_1.required' => __('web.register.validation.subcategory_required'),
                'subcategory_1.exists' => __('web.register.validation.subcategory_invalid'),
                'subcategory_2.exists' => __('web.register.validation.subcategory_invalid'),
                'subcategory_2.different' => __('web.register.validation.subcategory_duplicate'),
                'subcategory_3.exists' => __('web.register.validation.subcategory_invalid'),
                'subcategory_3.different' => __('web.register.validation.subcategory_duplicate'),
                'privacy_consent.required' => __('web.register.validation.privacy'),
                'privacy_consent.accepted' => __('web.register.validation.privacy'),
            ];

            // Validate the input
            $validated = $request->validate($rules, $messages);

            // Use database transaction to ensure data consistency
            DB::beginTransaction();

            try {
                // Prepare user data
                $userData = [
                    'name' => $validated['name'],
                    'surname' => $validated['surname'],
                    'username' => $validated['username'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                    'user_type' => $userType,
                ];

                // Add business_name for professionals
                if ($userType == 3 && isset($validated['business_name'])) {
                    $userData['business_name'] = $validated['business_name'];
                }

                // Create user
                $user = User::create($userData);

                // Prepare profile data
                $profileData = [
                    'user_id' => $user->id,
                    'country' => $validated['country'],
                    'city' => $validated['city'],
                ];

                // Add conditional profile fields
                if ($userType == 2) {
                    // Customer
                    $profileData['date_of_birth'] = $validated['date_of_birth'];
                    $profileData['cap'] = $validated['cap'];
                    $profileData['is_provider'] = false;
                } elseif ($userType == 3) {
                    // Professional/Seller
                    $profileData['cap'] = $validated['cap'];
                    $profileData['is_provider'] = true;
                    // Address is optional for professionals
                    if (isset($validated['address']) && !empty($validated['address'])) {
                        $profileData['address'] = $validated['address'];
                    }
                }

                // Create user profile
                $userProfile = UserProfile::create($profileData);

                // For professionals, attach subcategories and handle payment method
                if ($userType == 3) {
                    $subcategories = [
                        ['subcategory_id' => $validated['subcategory_1'], 'priority' => 1],
                    ];

                    if (!empty($validated['subcategory_2'])) {
                        $subcategories[] = ['subcategory_id' => $validated['subcategory_2'], 'priority' => 2];
                    }

                    if (!empty($validated['subcategory_3'])) {
                        $subcategories[] = ['subcategory_id' => $validated['subcategory_3'], 'priority' => 3];
                    }

                    foreach ($subcategories as $subcategory) {
                        \App\Models\UserSubcategory::create([
                            'user_id' => $user->id,
                            'subcategory_id' => $subcategory['subcategory_id'],
                            'priority' => $subcategory['priority'],
                        ]);
                    }

                    // Handle Stripe payment method for professionals
                    if ($request->has('payment_method_id') && !empty($request->input('payment_method_id'))) {
                        try {
                            Stripe::setApiKey(config('services.stripe.secret'));
                            
                            // Check if we're in local/test environment and using test keys
                            $stripeSecret = config('services.stripe.secret');
                            $isTestMode = strpos($stripeSecret, 'sk_test_') === 0;
                            
                            // Create Stripe customer
                            $customer = Customer::create([
                                'email' => $user->email,
                                'name' => $user->name . ' ' . $user->surname,
                            ]);
                            
                            // Attach payment method to customer
                            PaymentMethod::retrieve($request->input('payment_method_id'))
                                ->attach(['customer' => $customer->id]);
                            
                            // Set as default payment method
                            Customer::update($customer->id, [
                                'invoice_settings' => [
                                    'default_payment_method' => $request->input('payment_method_id'),
                                ],
                            ]);
                            
                            // Update user with Stripe customer ID and payment method
                            $user->update([
                                'stripe_customer_id' => $customer->id,
                                'default_payment_method' => $request->input('payment_method_id'),
                            ]);
                        } catch (\Stripe\Exception\CardException $e) {
                            // Card-specific errors
                            Log::error('Stripe card error during registration: ' . $e->getMessage());
                            // In local, provide more context
                            if (config('app.env') === 'local') {
                                Log::info('Make sure you are using TEST Stripe keys: pk_test_... and sk_test_...');
                            }
                            // Continue with registration even if Stripe fails
                        } catch (\Exception $e) {
                            // Log Stripe error but don't fail registration
                            Log::error('Stripe error during registration: ' . $e->getMessage());
                            // Continue with registration even if Stripe fails
                        }
                    }
                }

                // Commit transaction
                DB::commit();

                // Send email verification notification
                $user->sendEmailVerificationNotification();

                // Redirect to email verification notice page
                return redirect()->route('verification.notice')
                    ->with('registered', true)
                    ->with('email', $user->email);

            } catch (\Exception $e) {
                // Rollback transaction on error
                DB::rollBack();
                throw $e;
            }

        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->validator)->withInput();
        } catch (\Exception $e) {
            Log::error('Registration error: '.$e->getMessage(), ['exception' => $e]);

            return back()
                ->with('error', __('web.register.generic_error'))
                ->withInput();
        }
    }
    public function loginProcess(Request $request)
    {
        // Validate input
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        // Soft-deleted users are excluded by SoftDeletes and cannot log in.
        $user = User::where('email', $request->email)->first();

        // User found?
        if (!$user || !Hash::check($request->password, $user->password)) {
            return back()->withErrors(['email' => 'Invalid credentials.']);
        }

        // Check if email is verified
        if (!$user->hasVerifiedEmail()) {
            Auth::login($user);
            return redirect()->route('verification.notice')
                ->withErrors(['email' => 'You must verify your email address before you can access. Check your email for the verification link.']);
        }

        // All good - log in user
        Auth::login($user);
        $request->session()->regenerate();

        // Check if user_type is 2 (customer) — preserve url.intended (e.g. booking calendar).
        if ($user->user_type != 2) {
            return redirect()->intended('/admin');
        }

        return redirect()->intended(route('web.index'))->with('success', 'Login successful!');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('web.login')->with('success', 'Logged out successfully.');
    }

    /**
     * Show the email verification notice page.
     */
    public function showVerificationNotice()
    {
        // Allow both authenticated and unauthenticated users to see this page
        // If authenticated but not verified, show resend option
        // If just registered, show success message
        return view('web.verify-email');
    }

    /**
     * Mark the user's email as verified.
     */
    public function verifyEmail(Request $request, $id, $hash)
    {
        $user = User::findOrFail($id);

        // Verify the hash matches
        if (!hash_equals((string) $hash, sha1($user->getEmailForVerification()))) {
            abort(403, 'Invalid verification link.');
        }

        // Check if already verified
        if ($user->hasVerifiedEmail()) {
            return redirect()->route('web.login')->with('success', 'Email already verified!');
        }

        // Mark email as verified
        if ($user->markEmailAsVerified()) {
            event(new \Illuminate\Auth\Events\Verified($user));
        }

        // Auto-login after verification
        Auth::login($user);

        // Redirect based on user type
        if ($user->user_type == 3) {
            return redirect('/admin')->with('success', 'Email verified successfully! You can now access the dashboard.');
        }

        return redirect()->route('web.index')->with('success', 'Email verified successfully! You can now access your account.');
    }

    /**
     * Resend the email verification notification.
     */
    public function resendVerificationEmail(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('web.index');
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'Verification link sent!');
    }

    /**
     * Resend the email verification notification for non-authenticated users.
     */
    public function resendVerificationEmailGuest(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email'
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user) {
            return back()->withErrors(['email' => 'User not found with this email address.']);
        }

        if ($user->hasVerifiedEmail()) {
            return back()->with('status', 'Email already verified!');
        }

        $user->sendEmailVerificationNotification();

        return back()->with('status', 'Verification link sent!')->with('email', $user->email);
    }


    public function gigContact(Request $request, $id)
    {
        // Step 1: Retrieve the gig by ID
        $gig = Gig::findOrFail($id); // Assuming Gig model exists and has an `id` column

        // Step 2: Get the receiver (user associated with this gig)
        $receiver = $gig->user; // Assuming `user()` relationship exists on the Gig model

        // Step 3: Check if the gig is active
        if ($gig->is_active != 1) {
            return response()->json(['message' => 'This gig is not active'], 400);
        }

        // Step 4: Check if the authenticated user is not the receiver
        if (Auth::id() === $receiver->id) {
            return response()->json(['message' => 'You cannot chat with yourself'], 400);
        }

        // Step 5: Check if a chat room already exists between the sender (authenticated user) and receiver
        $chatRoom = ChatRoom::updateOrCreate(
            [
                'sender_id' => Auth::id(),  // Authenticated user's ID
                'receiver_id' => $receiver->id, // Receiver's ID (user associated with the gig)
            ],
            [
                // Additional fields to be updated/created
                'is_active' => 1,  // Set the chat room as active
            ]
        );

        $url = "/chat?chat_room_id=". $chatRoom->id;
        return redirect($url);
    }

    /**
     * Show the form for requesting a password reset link.
     */
    public function showForgotPasswordForm()
    {
        return view('web.forgot-password');
    }

    /**
     * Send a reset link to the given user.
     */
    public function sendResetLinkEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
        ]);

        // Send password reset link
        $status = Password::sendResetLink(
            $request->only('email')
        );

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __($status))
            : back()->withErrors(['email' => __($status)]);
    }

    /**
     * Show the form for resetting the password.
     */
    public function showResetPasswordForm($token)
    {
        return view('web.reset-password', ['token' => $token, 'email' => request('email')]);
    }

    /**
     * Reset the given user's password.
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill([
                    'password' => Hash::make($password)
                ])->setRememberToken(Str::random(60));

                $user->save();

                event(new PasswordReset($user));
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('web.login')->with('status', __($status))
            : back()->withErrors(['email' => [__($status)]]);
    }
}
