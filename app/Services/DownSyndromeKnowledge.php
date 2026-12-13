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
                'Start with the child’s interests, use clear steps and allow time to respond. Build on strengths and adapt activities with their teachers and therapy team. Downstream’s Activities page provides published learning content; suitability depends on the individual child.'],
            ['(?:what (?:therapies|support) (?:help|are available for) (?:children with )?down syndrome|how (?:can|does) (?:speech|physical|occupational) therapy help (?:children with )?down syndrome)', 'Therapy and support', $nih,
                'Speech and language therapy can support communication; physical therapy can support movement; occupational therapy can support everyday skills. A qualified professional should assess the person and agree on goals with them and their family.'],
            ['(?:what medication is recommended for down syndrome|what medicine (?:treats|cures) down syndrome|does my child have down syndrome|can you diagnose down syndrome)', 'Individual medical questions', $management,
                'I can explain general Down syndrome information, but I cannot diagnose someone or recommend medication or doses. Down syndrome has no single standard medicine; associated health conditions need individual assessment by a qualified clinician. You can browse Downstream’s Doctors page for professional support.'],
        ];
        foreach ($topics as $index => [$pattern, $title, $url, $content]) {
            if (preg_match('~\A(?:'.$pattern.')\z~u', $query) === 1) {
                return ['id' => 'down-syndrome-'.$index, 'title' => $title, 'url' => $url,
                    'content' => $content.' This is general educational information, not a personal medical assessment.'];
            }
        }
        return null;
    }
}
