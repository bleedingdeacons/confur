<?php

namespace Confur\Shortcodes;

use Confur\Utils\HtmlHelper;

/**
 * Concept shortcode handler
 */
class ConceptShortcode
{
    private const CONCEPTS = [
        1 => 'Final Responsibility & Authority: Ultimate authority and final responsibility for A.A. services always rest with the collective conscience of the fellowship as a whole.',
        2 => 'General Service Conference: Groups delegate active maintenance of world (or national) services to the General Service Conference, making it the active voice and conscience of the fellowship.',
        3 => 'Right of Decision: Service bodies and trusted servants are given the "Right of Decision" to act on matters within their scope and use their best judgment.',
        4 => 'Right of Participation: A "Right of Participation" ensures all parts of the fellowship have a voice and proportional representation.',
        5 => 'Right of Appeal: A "Right of Appeal" protects minority opinions and ensures grievances or petitions get a fair hearing.',
        6 => 'Trustees & Initiative: The General Service Board (made up of trustees) holds chief initiative and active responsibility in managing service affairs.',
        7 => 'Charters & Authority: The board\'s charter and bylaws are legal instruments, while the Conference\'s authority rests on tradition and A.A.\'s purse strings.',
        8 => 'Planning & Administration: Trustees act as principal planners and administrators of overall policy and finances, overseeing day-to-day service offices.',
        9 => 'Good Service Leadership: Strong, capable leadership at all service levels is vital to keep A.A. healthy and effective.',
        10 => 'Equal Authority & Responsibility: Every service responsibility should be matched by an equal, clearly defined amount of authority.',
        11 => 'Committees & Staff: Trustees should be supported by capable committees, executives, staff, and consultants.',
        12 => 'General Warranties: The Conference operates under spiritual warranties—staying democratic, non-punitive, non-governmental, financially prudent, and free of dangerous wealth, power, or public controversy.'
    ];

    /**
     * Render concept shortcode
     *
     * @param array<string, mixed> $atts Shortcode attributes
     * @param string|null $content Shortcode content
     * @return string Rendered HTML
     */
    public function render(array $atts = [], ?string $content = null): string
    {
        $number = isset($atts['number']) ? (int) trim($atts['number']) : 0;

        if (!isset(self::CONCEPTS[$number])) {
            return '';
        }

        $conceptText = self::CONCEPTS[$number];
        $pdfUrl = "https://aaws.widen.net/content/7db5axmhcu/pdf/smf-195_the_twelve_concepts_of_aa_long_form.pdf";
        $pdfName = "ConceptsLongForm.pdf";

        $pdfLink = HtmlHelper::generatePdfLink($pdfUrl, $pdfName, '(Long Form)');

        return "Concept {$number}. \"{$conceptText}\" {$pdfLink}";
    }
}
