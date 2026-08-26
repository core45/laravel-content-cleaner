<?php

declare(strict_types=1);

return [

    'verification' => [
        'title' => 'Content verification',
        'action' => 'Verify content',
        'run' => 'Run verification',
        'never_run' => 'Not verified yet',
        'stale' => 'Content changed since the last verification',
    ],

    'claims' => [
        'marks' => 'No invisible marks',
        'provenance' => 'No AI provenance metadata',
        'human' => 'Reads as human',
        'cadence' => 'AI cadence markers',
    ],

    'status' => [
        'pass' => 'Pass',
        'fail' => 'Fail',
        'unknown' => 'Not checked',
        'unavailable' => 'Service unavailable',
        'insufficient_text' => 'Not enough text to score',
        'locale_not_supported' => 'Not scored for this language',
    ],

    'outcome' => [
        'cleaned' => 'Cleaned',
        'unchanged' => 'Already clean',
        'skipped' => 'Nothing to clean',
        'disabled' => 'Cleaning disabled',
        'failed' => 'Cleaning failed, content stored unchanged',
    ],

    'summary' => [
        'removed' => ':count invisible character removed|:count invisible characters removed',
        'replaced' => ':count character replaced|:count characters replaced',
        'metadata_dropped' => ':count metadata block dropped|:count metadata blocks dropped',
        'markers_found' => ':count cadence marker found|:count cadence markers found',
    ],

    'notice' => [
        'pixel_watermark' => 'Metadata and provenance only. Watermarks embedded in the image pixels are not removed.',
        'not_a_certificate' => 'This confirms no marks were found by this tool. It cannot certify that a vendor detector would fail.',
        'score_not_comparable' => 'The cadence score is a local diagnostic and is not comparable to the AI detection score.',
    ],

];
