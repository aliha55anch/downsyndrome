<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityLesson;
use App\Models\DoctorProfile;

/** Read-only public projections: never retrieve patient, credential, payment or admin records. */
class ChatbotKnowledgeService
{
    public function retrieve(string $question, int $limit = 12): array
    {
        $query = mb_strtolower(trim($question));
        $query = trim(preg_replace('/\s+/u', ' ', $query), " \t\n\r\0\x0B?.!");
        $query = preg_replace('/^please /', '', $query);
        $query = preg_replace('/^(?:on |in |about )?(?:downstream|little steps)[,:]? /', '', $query);
        $query = preg_replace('/ (?:on|in|at|for|from|about) (?:the )?(?:downstream|little steps)(?: website| platform| app)?$/', '', $query);
        $how = '(?:how (?:do|can) i|where (?:do|can) i|where to)';
        if ($education = app(DownSyndromeKnowledge::class)->retrieve($query)) return [$education];
        // Match the WHOLE question, not a topic keyword inside an arbitrary prompt.
        $patterns = [
            'about' => '(?:what is (?:downstream|little steps)|about|what (?:is|does) (?:this|the) (?:website|platform|app)(?: do)?|what (?:services|features) (?:are available|do you offer|does (?:downstream|little steps) (?:offer|have))|(?:tell me about|explain|show me) (?:the )?(?:platform|website|services|downstream|little steps)|services)',
            'activities' => '(?:'.$how.' (?:find|browse|view|filter|access) (?:the )?(?:published )?(?:learning )?activities|how do (?:the )?activities work)',
            'lessons' => '(?:'.$how.' (?:open|find|view|read|navigate|access) (?:the )?(?:lessons|lesson content|lesson sections|educational content)|how do (?:the )?lessons work|(?:explain|tell me about) (?:the )?lesson (?:outline|sidebar|pagination|content)|how (?:do|can) i (?:hide|show) (?:the )?(?:sidebar|lesson outline))',
            'lesson_catalog' => '(?:(?:show|list)(?: me)? (?:the )?(?:available |published )?lessons|what lessons are available)',
            'activity_catalog' => '(?:(?:show|list)(?: me)? (?:the )?(?:available |published |learning )?activities|what activities are (?:available|published)|available activities)',
            'doctors' => '(?:(?:show|list)(?: me)? (?:the )?(?:available |verified |approved )?(?:doctors|professionals)|(?:what|which) doctors are (?:available|listed)|'.$how.' (?:find|browse|view) (?:a |the )?(?:doctors?|doctor profiles?|professionals?)|doctor profiles?|doctors)',
            'booking' => '(?:(?:'.$how.'|i want to) (?:book|schedule|make) (?:an? |the )?(?:appointment|consultation)(?: with a doctor)?|(?:explain|tell me about) (?:the )?(?:appointment |slot )?booking(?: process)?|how does (?:appointment |slot )?booking work|book an appointment)',
            'slots' => '(?:'.$how.' (?:check|find|see|view) (?:a doctor\x27s |doctor )?(?:available )?(?:slots|availability|appointment slots)|(?:show|list)(?: me)? (?:available )?(?:appointment )?slots|(?:what|which) (?:appointment )?slots are available|available slots|doctor availability)',
            'payments' => '(?:'.$how.' (?:pay|make a payment)(?: for (?:an?|my) (?:appointment|booking))?|how (?:does|do) (?:safepay|payment|payments) work|(?:tell me about|explain) (?:safepay|payments|payment verification)|(?:is|why is) (?:my )?payment (?:pending|unconfirmed)|(?:do i need|why is there) a password (?:on|for) safepay|payment status|safepay)',
            'status' => '(?:'.$how.' (?:track|check|view|find|see) (?:my |the )?(?:bookings|appointments|appointment status|appointment history|payment history)|(?:explain|what are) (?:the )?appointment statuses|appointment history)',
            'cancel' => '(?:(?:'.$how.'|can i) cancel (?:an?|my|the) (?:appointment|booking)|(?:explain|what is) (?:the )?cancellation (?:policy|process)|cancellation policy)',
            'reschedule' => '(?:(?:'.$how.'|can i) reschedule (?:an?|my|the) (?:appointment|booking)|(?:explain|what is) (?:the )?rescheduling (?:policy|process)|reschedule an appointment)',
            'refunds' => '(?:'.$how.' (?:request|check|track) (?:a |my )?refund|how do refunds work|(?:explain|what is) (?:the )?refund (?:policy|process)|refunds)',
            'doctor_portal' => '(?:(?:how (?:do|can) doctors|how do i) (?:manage|update|edit|publish|add) (?:my |their )?(?:doctor profile|availability|appointment slots|consultation settings)|(?:tell me about|explain) (?:the )?doctor dashboard|doctor dashboard)',
            'patient_portal' => '(?:(?:tell me about|explain|where is) (?:the |my )?(?:patient|user) dashboard|'.$how.' (?:track|view) (?:learning |activity )?progress|patient dashboard|user dashboard)',
            'admin_portal' => '(?:(?:tell me about|explain) (?:the )?admin dashboard|what can admins manage|admin dashboard)',
            'contact' => '(?:'.$how.' contact (?:support|the team|downstream|little steps)|contact(?: support)?|where is the contact page)',
            'account' => '(?:'.$how.' (?:register|sign up|create an account|log in|sign in|reset my password)|(?:explain|tell me about) (?:account registration|doctor registration)|how (?:do|can) i register as a doctor)',
        ];
        foreach ($patterns as $intent => $pattern) {
            if (preg_match('~\A'.$pattern.'\z~u', $query) !== 1) continue;
            if ($intent === 'doctors') return $this->doctors(null, $limit);
            if ($intent === 'activity_catalog') return $this->activities(null, $limit);
            if ($intent === 'lesson_catalog') return $this->lessons(null, $limit);
            return [$this->guide($intent)];
        }
        // Names must match an actual public entity exactly; no private user lookup.
        if (preg_match('/\A(?:tell me about|show me|view) (?:doctor|dr\.?) ([\pL .\x27-]{2,100})\z/u', $query, $match)) return $this->doctors($match[1], $limit);
        if (preg_match('/\A(?:tell me about|show me|view) (?:the )?activity ([\pL\pN .\x27-]{2,100})\z/u', $query, $match)) return $this->activities($match[1], $limit);
        if (preg_match('/\A(?:tell me about|show me|view) (?:the )?lesson ([\pL\pN .\x27-]{2,100})\z/u', $query, $match)) return $this->lessons($match[1], $limit);
        return [];
    }

    /**
     * Finds reviewed answers from the words in a freely worded question. retrieve() handles exact questions first.
     *
     * @param  bool  $related  the conversation is already about Down syndrome
     */
    public function search(string $question, bool $related): array
    {
        $text = mb_strtolower($question);
        $aboutCondition = $related || DownSyndromeKnowledge::mentions($text);
        $aboutChild = preg_match('~\b(?:my|our|a) (?:(?:little|young|new|\d+[ -]year[ -]old) )?(?:child|kid|son|daughter|baby|toddler|brother|sister)\b|\b(?:children|kids) with\b~u', $text) === 1;
        // Writing, coding or homework requests are not questions about this website, even when they use its words.
        $otherTask = preg_match('~\b(?:write|compose|translate|solve|calculate|generate)\b|\b(?:python|javascript|php|code|poem|essay|recipe|joke)\b~u', $text) === 1;
        if ($otherTask && ! $aboutCondition) return [];

        $site = [
            'refunds' => '~\brefund\w*|\bmoney back\b~u',
            'reschedule' => '~\breschedul\w*|\b(?:change|move)\b.{0,25}\b(?:appointment|booking|time|date)\b~u',
            'cancel' => '~\bcancel\w*~u',
            'payments' => '~\b(?:pay|paying|paid|payment|payments|safepay|card|checkout|fee|fees|cost|costs|price|prices)\b~u',
            'status' => '~\b(?:my|check|see|track|where)\b.{0,25}\b(?:appointments?|bookings?)\b~u',
            'slots' => '~\b(?:slots?|availability|available times?)\b~u',
            'booking' => '~\b(?:book|booking|schedule|arrange|make|get|need|want)\b.{0,30}\b(?:appointments?|consultations?|doctors?|specialists?|visits?|sessions?)\b|\bappointments?\b|\bconsultations?\b|\b(?:see|talk to|speak (?:to|with)|consult|find) (?:a |an |the )?(?:doctor|specialist|pediatrician|therapist)\b~u',
            'account' => '~\b(?:sign ?up|register|registration|create (?:an |my )?account|log ?in|sign ?in|password|verif\w* (?:my )?email|verification (?:email|link))\b~u',
            'contact' => '~\b(?:contact|reach|email|call|message)\b.{0,20}\b(?:you|us|team|support|someone|admin)\b~u',
            'about' => '~\b(?:this|your|the) (?:website|web ?site|site|platform|app|page)\b|\bwhat (?:do|can) you (?:offer|provide|do)\b|\b(?:services?|features)\b|\bwho (?:are|made) (?:you|this)\b|\blittle steps\b|\bsupport (?:is|are) available\b~u',
            'lessons' => '~\blessons?\b~u',
            'activities' => '~\bactivit(?:y|ies)\b.{0,30}\b(?:available|here|offer|have|find|website|site|provide)\b|\b(?:find|show|which|what|any|see|open)\b.{0,25}\bactivit(?:y|ies)\b~u',
            'patient_portal' => '~\b(?:progress|dashboard|child profile|add (?:a|my) child)\b~u',
        ];
        $found = [];
        foreach ($site as $intent => $pattern) {
            if (preg_match($pattern, $text) === 1) $found[] = $this->guide($intent);
            if (count($found) === 2) break;
        }
        // A question such as "how can this website help children with Down syndrome?" is about the website.
        if ($found !== [] && ($found[0]['id'] === 'about' || ! DownSyndromeKnowledge::mentions($text))) return $found;

        $education = app(DownSyndromeKnowledge::class)->search($text, $aboutCondition || $aboutChild);

        return $education !== [] ? array_slice(array_merge($education, $found), 0, 2) : $found;
    }

    /** A general starting point when someone asks about Down syndrome in a way no reviewed answer covers. */
    public function overview(): array
    {
        return app(DownSyndromeKnowledge::class)->retrieve('what is down syndrome');
    }

    /** Every reviewed website guide, used as reference notes for the conversational assistant. */
    public function platformGuides(): array
    {
        return array_map(fn ($intent) => $this->guide($intent), ['about', 'activities', 'lessons', 'booking', 'slots', 'payments', 'status', 'cancel', 'reschedule', 'refunds', 'doctor_portal', 'patient_portal', 'admin_portal', 'contact', 'account']);
    }

    public function publicDoctors(int $limit = 12): array
    {
        return $this->doctors(null, $limit);
    }

    public function publicActivities(int $limit = 12): array
    {
        return $this->activities(null, $limit);
    }

    private function guide(string $intent): array
    {
        $guides = [
            'about' => ['About Little Steps', '/', 'Little Steps supports families of children with Down syndrome. It offers published learning activities and lessons you can do at home, progress tracking for each child, profiles of verified doctors, online and in-person appointment booking, and clear information about Down syndrome. Create a free parent account to open activities and book a doctor.'],
            'activities' => ['Learning activities', '/activities', 'Sign in, then browse published activities on the Activities page. Filter by age group or development area, then open an activity for its materials, instructions, and available lessons. Sign in as a parent to enroll and track progress for children you manage.'],
            'lessons' => ['Lesson content', '/activities', 'Open an activity, select a lesson, then read its content one section per page. Use the section outline to jump to a section or Previous and Next to move through the lesson. You can hide the outline to give the content more space. Videos and images fit within the reader. Enrolled parents can resume their saved section; completion remains linked to their selected child.'],
            'booking' => ['Book an appointment', '/doctors', 'Find a doctor, open their public profile, choose an active consultation option and an available slot, and confirm your booking. Sign in with a verified patient account. Paid bookings are confirmed only after Safepay payment is verified; free bookings do not require payment.'],
            'slots' => ['Available appointment slots', '/doctors/slots', 'Use the appointment browser or a doctor’s booking page to check current times. Each time is for one patient and shows as available, temporarily reserved or booked. Availability changes as patients reserve times. A time shown earlier is not guaranteed until your booking is confirmed. Times are displayed in the doctor’s timezone.'],
            'payments' => ['Safepay payments', '/payment-history', 'Each doctor sets the consultation fee, and it is shown before you confirm a booking. Complete payment through the Safepay link for your reserved appointment. Returning from checkout alone does not prove payment: the server must verify Safepay’s notification. Guest checkout does not require creating a password; Safepay may offer optional saved-card account access. Check payment history before paying again after an uncertain result.'],
            'status' => ['Appointment status and history', '/appointments', 'Sign in to your patient account and open Appointments for upcoming bookings and items needing attention. Open an appointment for its status, payment record and visit details. Appointment History lists past and ended bookings; Payment History lists payment attempts. I cannot retrieve anyone’s private booking records.'],
            'cancel' => ['Appointment cancellation', '/appointments', 'Patients can request cancellation more than 24 hours before the appointment starts. The doctor reviews the request, and the booking remains scheduled until that decision. A cancellation and a completed refund are separate statuses.'],
            'reschedule' => ['Reschedule an appointment', '/appointments', 'Open a confirmed appointment and use Reschedule more than 24 hours before its start. Choose an available replacement time. The application checks capacity again before updating the booking. Review the updated time and visit details afterwards.'],
            'refunds' => ['Refund review', '/payment-history', 'Eligible cancelled paid appointments can create a refund-review case. A review or processing status does not mean money has been returned. Refunds are recorded as successful only after verified provider notification. Contact support for a specific payment; do not post financial details here.'],
            'doctor_portal' => ['Doctor dashboard', '/doctor', 'Doctors use their own portal to maintain their profile and verification documents, consultation options, availability and appointment slots. Doctors manage only their own patient appointments, cancellation requests and appointment outcomes. Public booking requires an approved, publicly listed profile and active availability.'],
            'patient_portal' => ['Patient dashboard', '/dashboard', 'Patients can manage their own family profiles, enroll in published activities, track learning progress, and review appointments and notifications. Private records remain in the authenticated dashboard; the chatbot cannot read or change them.'],
            'admin_portal' => ['Administration', '/', 'Administrators manage doctor verification, users, appointments, activities and other administrative areas. Staff access depends on assigned permissions. The chatbot cannot enter the admin portal, change records, or grant permissions.'],
            'contact' => ['Contact the team', '/contact', 'Use the Contact page to send the platform team a message. Verified office hours are not available to this chatbot. Please do not share account passwords or payment credentials in chat.'],
            'account' => ['Account access', '/login', 'Use Register to create a patient account and verify your email before booking. Doctors use the separate doctor registration and verification workflow. If you cannot sign in, use Forgot password on the login page. Never send your password, reset link or verification code to this chatbot.'],
        ];
        [$title, $url, $content] = $guides[$intent];
        return ['id' => $intent, 'title' => $title, 'url' => $url, 'content' => $content];
    }

    private function doctors(?string $name, int $limit): array
    {
        return DoctorProfile::query()->publiclyBookable()->select(['id', 'user_id', 'professional_title', 'specialty', 'city'])
            ->with(['user:id,name', 'consultationOptions' => fn ($q) => $q->where('is_active', true)->select(['id', 'doctor_profile_id', 'type', 'fee', 'duration_minutes'])])
            ->when($name !== null, fn ($q) => $q->whereHas('user', fn ($u) => $u->whereRaw('LOWER(name) = ?', [$name])))
            ->orderBy('id')->limit(min(12, max(1, $limit)))->get()->map(function ($profile): array {
                $title = $this->label(trim($profile->professional_title.' '.$profile->user->name));
                $options = $profile->consultationOptions->map(fn ($option) => ($option->type === 'online' ? 'Online' : 'In-person')
                    .' ('.(int) $option->duration_minutes.' minutes; '.strtoupper(config('app.currency', 'PKR')).' '.number_format((float) $option->fee, 2).')')->implode('; ');
                return ['id' => 'doctor-'.$profile->id, 'title' => $title, 'url' => '/doctors/'.$profile->id,
                    'content' => $title.' — '.$this->label($profile->specialty).', '.$this->label($profile->city).'. '
                        .($options !== '' ? 'Listed consultation options: '.$options.'. ' : 'No active consultation options are listed. ')
                        .'Open the public profile to check current availability.'];
            })->all();
    }

    private function activities(?string $title, int $limit): array
    {
        return Activity::published()->select(['id', 'title', 'age_group', 'development_area'])
            ->when($title !== null, fn ($q) => $q->whereRaw('LOWER(title) = ?', [$title]))
            ->orderBy('id')->limit(min(12, max(1, $limit)))->get()->map(fn ($activity) => [
                'id' => 'activity-'.$activity->id, 'title' => $this->label($activity->title), 'url' => '/activities/'.$activity->id,
                'content' => $this->label($activity->title).' — '.$this->label($activity->age_group).'; '.$this->label($activity->development_area)
                    .'. Open this published activity for its current instructions and lessons.',
            ])->all();
    }

    private function label(?string $value): string
    {
        return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', strip_tags($value ?? ''))), 0, 160);
    }

    private function lessons(?string $title, int $limit): array
    {
        return ActivityLesson::whereHas('activity', fn ($q) => $q->published())
            ->select(['id', 'activity_id', 'title'])->with('activity:id,title')
            ->when($title !== null, fn ($q) => $q->whereRaw('LOWER(title) = ?', [$title]))
            ->orderBy('activity_id')->orderBy('position')->limit(min(12, max(1, $limit)))->get()->map(fn ($lesson) => [
                'id' => 'lesson-'.$lesson->id, 'title' => $this->label($lesson->title),
                'url' => '/activities/'.$lesson->activity_id.'/lessons/'.$lesson->id,
                'content' => $this->label($lesson->title).' is a lesson in '.$this->label($lesson->activity->title).'. Open the lesson to read its published sections and media.',
            ])->all();
    }
}
