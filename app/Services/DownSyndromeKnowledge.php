<?php

namespace App\Services;

/** Reviewed educational answers, never diagnoses or personalized treatment. */
class DownSyndromeKnowledge
{
    public function retrieve(string $query): ?array
    {
        $query = str_replace(['downsyndrome', "down's syndrome", 'down’s syndrome'], 'down syndrome', $query);
        $cdc = 'https://www.cdc.gov/birth-defects/about/down-syndrome.html';
        $nih = 'https://www.nichd.nih.gov/health/topics/down/conditioninfo/treatments';
        $management = 'https://health.nih.gov/health-topics-a-z/down-syndrome';
        $topics = [
            ['(?:what is|explain|tell me about|what causes|what is the cause of) down syndrome', 'Understanding Down syndrome', $cdc,
                'Down syndrome is a genetic condition involving an extra full or partial copy of chromosome 21. It affects development, but abilities and support needs vary from person to person. It is not contagious and is not anyone’s fault.'],
            ['(?:is down syndrome contagious|can (?:you|i) catch down syndrome)', 'Down syndrome and genetics', $cdc,
                'No. Down syndrome is a genetic condition, not an infection. It cannot be caught through contact with another person.'],
            ['(?:what are (?:the )?(?:types|different types) of down syndrome)', 'Types of Down syndrome', $cdc,
                'The main types are trisomy 21, translocation Down syndrome and mosaic Down syndrome. A clinician or genetic counselor can explain an individual’s chromosome test results; the type alone does not predict their abilities.'],
            ['(?:what are (?:the )?(?:signs|symptoms|features) of down syndrome|how does down syndrome affect (?:a child|children|development))', 'Development and health', $cdc,
                'Down syndrome can affect muscle tone, learning, speech and development. Some people also have associated health conditions. Features vary and appearance or milestones alone cannot establish a diagnosis. A qualified clinician can assess concerns.'],
            ['(?:how is down syndrome (?:diagnosed|detected)|what tests (?:detect|diagnose) down syndrome)', 'Screening and diagnosis', $cdc,
                'Screening estimates the chance of Down syndrome; it does not confirm a diagnosis. Diagnostic tests examine genetic material. Discuss the benefits, limitations and risks of testing with a qualified clinician or genetic counselor.'],
            ['(?:is there a cure for down syndrome|can down syndrome be cured|what (?:are the treatments|treatments are available) for down syndrome)', 'Support and treatment', $management,
                'There is no single treatment or cure for Down syndrome. Care supports each person’s development and addresses associated health conditions. Early intervention, speech and language therapy, occupational therapy and physical therapy may help, depending on individual needs.'],
            ['(?:what is early intervention(?: for down syndrome)?|how does early intervention help(?: children with down syndrome)?)', 'Early intervention', $nih,
                'Early intervention provides developmental support for young children and their families. A team can help with communication, movement and everyday skills. Ask your child’s clinician about a local assessment and suitable services.'],
            ['(?:(?:how (?:can|do) i|how to) (?:help|support|teach) (?:my |a )?child with down syndrome|what (?:activities|learning activities) (?:help|are suitable for) children with down syndrome)', 'Learning and everyday support', $nih,
                'Start with the child’s interests, use clear steps and allow time to respond. Build on strengths and adapt activities with their teachers and therapy team. Little Steps’ Activities page provides published learning content; suitability depends on the individual child.'],
            ['(?:what (?:therapies|support) (?:help|are available for) (?:children with )?down syndrome|how (?:can|does) (?:speech|physical|occupational) therapy help (?:children with )?down syndrome)', 'Therapy and support', $nih,
                'Speech and language therapy can support communication; physical therapy can support movement; occupational therapy can support everyday skills. A qualified professional should assess the person and agree on goals with them and their family.'],
            ['(?:what medication is recommended for down syndrome|what medicine (?:treats|cures) down syndrome|does my child have down syndrome|can you diagnose down syndrome)', 'Individual medical questions', $management,
                'I can explain general Down syndrome information, but I cannot diagnose someone or recommend medication or doses. Down syndrome has no single standard medicine; associated health conditions need individual assessment by a qualified clinician. You can browse Little Steps’ Doctors page for professional support.'],
        ];
        foreach ($topics as $index => [$pattern, $title, $url, $content]) {
            if (preg_match('~\A(?:'.$pattern.')\z~u', $query) === 1) {
                return ['id' => 'down-syndrome-'.$index, 'title' => $title, 'url' => $url,
                    'content' => $content.' This is general educational information, not a personal medical assessment.'];
            }
        }
        return null;
    }

    /** Words that show the conversation is about Down syndrome itself. */
    public static function mentions(string $text): bool
    {
        return preg_match('~\bdown[\s\x27’-]{0,2}s?[\s-]?(?:syndrome|syndrom|sindrome|syndrom)\b|\btrisomy\b|\bdowns\b|\bdown[\x27’]s\b~u', mb_strtolower($text)) === 1;
    }

    /**
     * Reviewed answers found by meaning words rather than by one exact sentence.
     * $related says the person is already talking about Down syndrome or about their own child.
     *
     * @return list<array{id: string, title: string, url: string, content: string}>
     */
    public function search(string $text, bool $related, int $limit = 2): array
    {
        if (! $related) return [];
        $cdc = 'https://www.cdc.gov/birth-defects/about/down-syndrome.html';
        $nih = 'https://www.nichd.nih.gov/health/topics/down/conditioninfo/treatments';
        $overview = 'https://health.nih.gov/health-topics-a-z/down-syndrome';
        // Either the exact question whose reviewed answer applies, or a title, source and answer of its own. Most specific first.
        $topics = [
            'medical' => ['~\b(?:medicines?|medications?|tablets?|drugs?|dos(?:e|es|age)|supplements?|vitamins?|prescri\w*)\b|\bdoes (?:my|he|she)\b.{0,30}\bhave down|\bdiagnose my\b~u', 'what medication is recommended for down syndrome'],
            'types' => ['~\b(?:types?|kinds?|forms?|mosaic\w*|translocation)\b~u', 'what are the types of down syndrome'],
            'contagious' => ['~\b(?:contagious|infectious|catch|spread)\b~u', 'is down syndrome contagious'],
            'screening' => ['~\b(?:diagnos\w*|detect\w*|screening|prenatal|amnio\w*|nipt|ultrasound|blood tests?|tested|pregnan\w*)\b~u', 'how is down syndrome diagnosed'],
            'cause' => ['~\b(?:caus\w*|why (?:do|does|did|is|are)|reasons?|genetic\w*|chromosomes?|inherit\w*|hereditary|fault|run in)\b~u', 'what causes down syndrome'],
            'speech' => ['~\b(?:speech|speak\w*|talk\w*|communicat\w*|language|words?|sign language|pronounc\w*)\b~u', 'Speech and communication', $nih,
                'Many children with Down syndrome understand more than they can say, and speech often comes later. Face your child, use short sentences, pause to give them time, and repeat and expand what they say. Gestures, signs and pictures support speech rather than delay it. A hearing check and a speech and language therapist can help you choose the next step.'],
            'movement' => ['~\b(?:walk\w*|crawl\w*|sit(?:ting)?|stand(?:ing)?|motor|muscles?|physical therap\w*|physiotherap\w*|balance|exercise)\b~u', 'Movement and motor skills', $nih,
                'Low muscle tone and flexible joints mean that sitting, crawling and walking often come later for children with Down syndrome, but most children do learn to walk. Short, playful practice every day helps, such as tummy time, reaching for toys and supported standing. A physical therapist can show you safe exercises for your child’s stage.'],
            'milestones' => ['~\b(?:milestones?|delay\w*|develop\w*|when (?:will|do|does|should)|slow|late)\b~u', 'Development and milestones', $cdc,
                'Children with Down syndrome usually reach the same milestones as other children, in their own time and often later. Compare your child with their own progress rather than with a chart, celebrate small steps, and share any loss of skills or worry with your child’s clinician.'],
            'behaviour' => ['~\b(?:behavio\w*|tantrums?|stubborn|angry|anger|aggress\w*|hit(?:s|ting)?|disciplin\w*|routines?|attention|focus)\b~u', 'Behaviour and routines', $nih,
                'Behaviour is often communication: a child may be tired, unwell, frustrated or unsure what is expected. Predictable routines, picture schedules, simple choices and praise for what goes well usually help more than punishment. If behaviour changes suddenly, ask a clinician to rule out pain, hearing or sleep problems.'],
            'daily' => ['~\b(?:feed\w*|eat(?:s|ing)?|food|swallow\w*|chew\w*|diet|weight|sleep\w*|toilet\w*|potty|dress\w*|bath\w*)\b~u', 'Everyday care', $nih,
                'Break daily tasks into small steps, do them in the same order each day, and let your child do the last step alone first. Low muscle tone can make feeding and chewing harder, and sleep problems are common. Coughing while eating, poor weight gain, snoring or pauses in breathing during sleep should be checked by a clinician.'],
            'school' => ['~\b(?:schools?|class\w*|teachers?|education|read(?:ing)?|maths?|inclusion|inclusive)\b~u', 'School and learning', $nih,
                'Many children with Down syndrome learn alongside other children with the right support. They are often strong visual learners, so pictures, demonstration and short, repeated practice work well. Share with the school what helps your child, and agree on a few clear goals together.'],
            'adult' => ['~\b(?:adults?|adulthood|grow(?:n|s|ing)? up|teen\w*|jobs?|work|employ\w*|independen\w*|marr\w*|life ?span|life expectancy|how long|future|live alone|old age|elderly)\b~u', 'Adulthood', $overview,
                'Many adults with Down syndrome work, study, have friendships and relationships, and live with some support. Life expectancy has risen greatly, and many people now live to about 60 or longer. Building everyday skills, choices and regular health checks from an early age supports independence.'],
            'health' => ['~\b(?:health\w*|heart|hearing|ears?|vision|eyes?|eyesight|thyroid|apn\w+|infections?|checkups?|check-ups?|doctor|complications?|problems?|risks?|medical)\b~u', 'Health checks', $cdc,
                'Some people with Down syndrome have related health conditions, such as heart conditions present from birth, hearing or vision problems, thyroid problems, ear infections and sleep apnea. Regular check-ups find these early, and many can be treated well. Ask your child’s clinician which checks are due; you can also browse the Doctors page here.'],
            'signs' => ['~\b(?:symptoms?|signs?|features?|characteristics?|look like|affect\w*|effects?|recogni[sz]e)\b~u', 'what are the symptoms of down syndrome'],
            'early' => ['~\b(?:early|infants?|newborn|toddlers?|start)\b~u', 'what is early intervention'],
            'treatment' => ['~\b(?:cure\w*|treat\w*|therap\w*|heal)\b~u', 'is there a cure for down syndrome'],
            'family' => ['~\b(?:famil\w*|siblings?|brothers?|sisters?|parents?|cope|coping|worried|worry|scared|afraid|sad|stress\w*|overwhelm\w*|tired|alone|accept)\b~u', 'Family support', $overview,
                'It is normal to feel worried or overwhelmed, and you do not have to manage alone. Talk with people you trust, share care where you can, and consider a local Down syndrome parent group. Brothers and sisters also do well with honest, simple answers and time of their own. If low mood lasts, please speak with a health professional.'],
            'awareness' => ['~\b(?:aware\w*|stigma|myths?|respect\w*|world down|explain to|bully\w*|language to use|say)\b~u', 'Awareness and respect', $cdc,
                'World Down Syndrome Day is on 21 March. You can raise awareness by using person-first language (“a child with Down syndrome”), talking about abilities as well as support needs, correcting myths kindly, and including people with Down syndrome in everyday activities.'],
            'care' => ['~\b(?:car(?:e|ing)|help\w*|support\w*|teach\w*|learn\w*|activit\w*|games?|play\w*|tips?|advice|guid\w*|raise|handle|improve)\b~u', 'how can i help my child with down syndrome'],
        ];
        $found = [];
        foreach ($topics as $key => $topic) {
            if (preg_match($topic[0], $text) !== 1) continue;
            $answer = count($topic) === 2 ? $this->retrieve($topic[1]) : ['id' => 'down-syndrome-'.$key, 'title' => $topic[1], 'url' => $topic[2],
                'content' => $topic[3].' This is general educational information, not a personal medical assessment.'];
            $found[$answer['id']] ??= $answer;
            // Never mix a medicine question with other advice.
            if ($key === 'medical' || count($found) === $limit) break;
        }

        return array_values($found);
    }
}
