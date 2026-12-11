<?php
/*
 * Dynamic Home Page
 * -----------------
 * Hero Slider
 * About Section
 * About Features
 *
 * Data is managed from the admin panel.
 */

require_once __DIR__ . '/admin/config.php';

/* =========================================================
   DATABASE CONNECTION
========================================================= */

$homeDb = null;

if (isset($pdo) && $pdo instanceof PDO) {
    $homeDb = $pdo;
} elseif (isset($conn) && $conn instanceof mysqli) {
    $homeDb = $conn;
} elseif (isset($mysqli) && $mysqli instanceof mysqli) {
    $homeDb = $mysqli;
}

/* =========================================================
   DEFAULT DATA
========================================================= */

$homeSliders = [];
$homeAbout = null;
$homeAboutFeatures = [];
$homeFacts = [];
$homeFactsSection = null;
$homeExperienceSection = null;
$homeExperiences = [];
$homeVideoSection = null;
$homeProcessSection = null;
$homeProcessSteps = [];
$homeEducationSection = null;
$homeEducations = [];
$homeSkillsSection = null;
$homeSkillGroups = [];
$homeSkills = [];
$homeFeaturedProjects = [];
$homeFeaturedSection = null;
$homeTestimonials = [];
$homeCtaSection = null;
$homeClientLogos = [];
$homeTestimonialsSection = null;

/* =========================================================
   DATABASE DATA
========================================================= */

try {
    if (!$homeDb) {
        throw new Exception(
            "Database connection not found."
        );
    }

    /* =====================================================
       HERO SLIDER
    ===================================================== */

    if ($homeDb instanceof PDO) {
        $sliderStmt = $homeDb->query(
            "SELECT
                category_one,
                category_two,
                title,
                project_link,
                image
             FROM home_sliders
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($sliderStmt) {
            $homeSliders = $sliderStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } elseif ($homeDb instanceof mysqli) {
        $sliderResult = $homeDb->query(
            "SELECT
                category_one,
                category_two,
                title,
                project_link,
                image
             FROM home_sliders
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($sliderResult) {
            $homeSliders = $sliderResult->fetch_all(MYSQLI_ASSOC);
        }
    }

    /* =====================================================
       ABOUT SECTION
    ===================================================== */

    if ($homeDb instanceof PDO) {
        $aboutStmt = $homeDb->query(
            "SELECT
                id,
                small_title,
                heading,
                description,
                image,
                button_text,
                button_link,
                status
             FROM home_about
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($aboutStmt) {
            $homeAbout = $aboutStmt->fetch(PDO::FETCH_ASSOC);
        }

        /* =================================================
           ABOUT FEATURES
        ================================================= */

        if ($homeAbout) {
            $featureStmt = $homeDb->prepare(
                "SELECT
                    id,
                    about_id,
                    icon,
                    title,
                    description,
                    sort_order,
                    status
                 FROM home_about_features
                 WHERE about_id = ?
                 AND status = 1
                 ORDER BY sort_order ASC, id ASC"
            );

            $featureStmt->execute([
                (int)$homeAbout['id']
            ]);

            $homeAboutFeatures = $featureStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } elseif ($homeDb instanceof mysqli) {
        /* =================================================
           ABOUT SECTION
        ================================================= */

        $aboutResult = $homeDb->query(
            "SELECT
                id,
                small_title,
                heading,
                description,
                image,
                button_text,
                button_link,
                status
             FROM home_about
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($aboutResult) {
            $homeAbout = $aboutResult->fetch_assoc();
        }

        /* =================================================
           ABOUT FEATURES
        ================================================= */

        if ($homeAbout) {
            $aboutId = (int)$homeAbout['id'];

            $featureResult = $homeDb->query(
                "SELECT
                    id,
                    about_id,
                    icon,
                    title,
                    description,
                    sort_order,
                    status
                 FROM home_about_features
                 WHERE about_id = {$aboutId}
                 AND status = 1
                 ORDER BY sort_order ASC, id ASC"
            );

            if ($featureResult) {
                $homeAboutFeatures = $featureResult->fetch_all(MYSQLI_ASSOC);
            }
        }
    }

    /* =====================================================
       HOME FACTS SECTION CONTENT
    ===================================================== */

    if ($homeDb instanceof PDO) {
        $sectionStmt = $homeDb->query(
            "SELECT
                id,
                heading,
                description,
                background_image,
                status
             FROM home_facts_section
             WHERE status = 1
             ORDER BY id DESC
             LIMIT 1"
        );

        if ($sectionStmt) {
            $homeFactsSection = $sectionStmt->fetch(PDO::FETCH_ASSOC);
        }
    } elseif ($homeDb instanceof mysqli) {
        $sectionResult = $homeDb->query(
            "SELECT
                id,
                heading,
                description,
                background_image,
                status
             FROM home_facts_section
             WHERE status = 1
             ORDER BY id DESC
             LIMIT 1"
        );

        if ($sectionResult) {
            $homeFactsSection = $sectionResult->fetch_assoc();
        }
    }

    /* =====================================================
       HOME FACTS
    ===================================================== */

    if ($homeDb instanceof PDO) {
        $factStmt = $homeDb->query(
            "SELECT
                id,
                title,
                value,
                sort_order,
                status
             FROM home_facts
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($factStmt) {
            $homeFacts = $factStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } elseif ($homeDb instanceof mysqli) {
        $factResult = $homeDb->query(
            "SELECT
                id,
                title,
                value,
                sort_order,
                status
             FROM home_facts
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($factResult) {
            $homeFacts = $factResult->fetch_all(MYSQLI_ASSOC);
        }
    }

    /* =====================================================
       HOME EXPERIENCE SECTION
    ===================================================== */

    if ($homeDb instanceof PDO) {
        $experienceSectionStmt = $homeDb->query(
            "SELECT
                id,
                section_label,
                small_title,
                heading,
                description,
                resume_text,
                resume_link,
                status
             FROM home_experience_section
             WHERE status = 1
             ORDER BY id DESC
             LIMIT 1"
        );

        if ($experienceSectionStmt) {
            $homeExperienceSection = $experienceSectionStmt->fetch(PDO::FETCH_ASSOC);
        }

        $experienceStmt = $homeDb->query(
            "SELECT
                id,
                company,
                period,
                icon,
                image,
                job_title,
                description,
                responsibilities,
                details_text,
                details_link,
                sort_order,
                status
             FROM home_experiences
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($experienceStmt) {
            $homeExperiences = $experienceStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } elseif ($homeDb instanceof mysqli) {
        $experienceSectionResult = $homeDb->query(
            "SELECT
                id,
                section_label,
                small_title,
                heading,
                description,
                resume_text,
                resume_link,
                status
             FROM home_experience_section
             WHERE status = 1
             ORDER BY id DESC
             LIMIT 1"
        );

        if ($experienceSectionResult) {
            $homeExperienceSection = $experienceSectionResult->fetch_assoc();
        }

        $experienceResult = $homeDb->query(
            "SELECT
                id,
                company,
                period,
                icon,
                image,
                job_title,
                description,
                responsibilities,
                details_text,
                details_link,
                sort_order,
                status
             FROM home_experiences
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($experienceResult) {
            $homeExperiences = $experienceResult->fetch_all(MYSQLI_ASSOC);
        }
    }

    /* =====================================================
       HOME VIDEO SECTION
    ===================================================== */

    if ($homeDb instanceof PDO) {
        $videoStmt = $homeDb->query(
            "SELECT
                id,
                image,
                video_link,
                heading,
                description,
                button_text,
                button_link,
                status
             FROM home_video_section
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($videoStmt) {
            $homeVideoSection = $videoStmt->fetch(PDO::FETCH_ASSOC);
        }
    } elseif ($homeDb instanceof mysqli) {
        $videoResult = $homeDb->query(
            "SELECT
                id,
                image,
                video_link,
                heading,
                description,
                button_text,
                button_link,
                status
             FROM home_video_section
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($videoResult) {
            $homeVideoSection = $videoResult->fetch_assoc();
        }
    }

    /* =====================================================
       HOME PROCESS SECTION
    ===================================================== */

    if ($homeDb instanceof PDO) {
        $processSectionStmt = $homeDb->query(
            "SELECT
                id,
                section_label,
                small_title,
                heading,
                heading_highlight,
                description,
                service_text,
                service_button_text,
                service_link,
                status
             FROM home_process_section
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($processSectionStmt) {
            $homeProcessSection = $processSectionStmt->fetch(PDO::FETCH_ASSOC);
        }

        if ($homeProcessSection) {
            $processStepStmt = $homeDb->query(
                "SELECT
                    id,
                    icon,
                    title,
                    small_title,
                    description,
                    sort_order,
                    status
                 FROM home_process_steps
                 WHERE status = 1
                 ORDER BY sort_order ASC, id ASC"
            );

            if ($processStepStmt) {
                $homeProcessSteps = $processStepStmt->fetchAll(PDO::FETCH_ASSOC);
            }
        }
    } elseif ($homeDb instanceof mysqli) {
        $processSectionResult = $homeDb->query(
            "SELECT
                id,
                section_label,
                small_title,
                heading,
                heading_highlight,
                description,
                service_text,
                service_button_text,
                service_link,
                status
             FROM home_process_section
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($processSectionResult) {
            $homeProcessSection = $processSectionResult->fetch_assoc();
        }

        if ($homeProcessSection) {
            $processStepResult = $homeDb->query(
                "SELECT
                    id,
                    icon,
                    title,
                    small_title,
                    description,
                    sort_order,
                    status
                 FROM home_process_steps
                 WHERE status = 1
                 ORDER BY sort_order ASC, id ASC"
            );

            if ($processStepResult) {
                $homeProcessSteps = $processStepResult->fetch_all(MYSQLI_ASSOC);
            }
        }
    }

    /* =====================================================
       HOME EDUCATION SECTION
    ===================================================== */

    if ($homeDb instanceof PDO) {
        $educationSectionStmt = $homeDb->query(
            "SELECT
                id,
                section_label,
                small_title,
                heading,
                heading_highlight,
                description,
                status
             FROM home_education_section
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($educationSectionStmt) {
            $homeEducationSection = $educationSectionStmt->fetch(PDO::FETCH_ASSOC);
        }

        /* =================================================
           HOME EDUCATION ITEMS
        ================================================= */

        $educationStmt = $homeDb->query(
            "SELECT
                id,
                icon,
                qualification,
                period,
                location,
                extra_value,
                institution,
                description,
                details_text,
                sort_order,
                status
             FROM home_educations
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($educationStmt) {
            $homeEducations = $educationStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } elseif ($homeDb instanceof mysqli) {
        /* =================================================
           HOME EDUCATION SECTION
        ================================================= */

        $educationSectionResult = $homeDb->query(
            "SELECT
                id,
                section_label,
                small_title,
                heading,
                heading_highlight,
                description,
                status
             FROM home_education_section
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($educationSectionResult) {
            $homeEducationSection = $educationSectionResult->fetch_assoc();
        }

        /* =================================================
           HOME EDUCATION ITEMS
        ================================================= */

        $educationResult = $homeDb->query(
            "SELECT
                id,
                icon,
                qualification,
                period,
                location,
                extra_value,
                institution,
                description,
                details_text,
                sort_order,
                status
             FROM home_educations
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($educationResult) {
            $homeEducations = $educationResult->fetch_all(MYSQLI_ASSOC);
        }
    }

    /* =====================================================
       HOME SKILLS SECTION
    ===================================================== */

    if ($homeDb instanceof PDO) {
        /* -------------------------------------------------
           SKILLS SECTION CONTENT
        ------------------------------------------------- */

        $skillsSectionStmt = $homeDb->query(
            "SELECT
                id,
                section_label,
                small_title,
                heading,
                heading_highlight,
                description,
                image,
                status
             FROM home_skills_section
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($skillsSectionStmt) {
            $homeSkillsSection = $skillsSectionStmt->fetch(PDO::FETCH_ASSOC);
        }

        /* -------------------------------------------------
           SKILL GROUPS
        ------------------------------------------------- */

        $skillGroupStmt = $homeDb->query(
            "SELECT
                id,
                group_name,
                group_number,
                description,
                layout_type,
                sort_order,
                status
             FROM home_skill_groups
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($skillGroupStmt) {
            $homeSkillGroups = $skillGroupStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        /* -------------------------------------------------
           INDIVIDUAL SKILLS
        ------------------------------------------------- */

        $skillsStmt = $homeDb->query(
            "SELECT
                id,
                group_id,
                skill_name,
                percentage,
                sort_order,
                status
             FROM home_skills
             WHERE status = 1
             ORDER BY group_id ASC, sort_order ASC, id ASC"
        );

        if ($skillsStmt) {
            $homeSkills = $skillsStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } elseif ($homeDb instanceof mysqli) {
        /* -------------------------------------------------
           SKILLS SECTION CONTENT
        ------------------------------------------------- */

        $skillsSectionResult = $homeDb->query(
            "SELECT
                id,
                section_label,
                small_title,
                heading,
                heading_highlight,
                description,
                image,
                status
             FROM home_skills_section
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($skillsSectionResult) {
            $homeSkillsSection = $skillsSectionResult->fetch_assoc();
        }

        /* -------------------------------------------------
           SKILL GROUPS
        ------------------------------------------------- */

        $skillGroupResult = $homeDb->query(
            "SELECT
                id,
                group_name,
                group_number,
                description,
                layout_type,
                sort_order,
                status
             FROM home_skill_groups
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($skillGroupResult) {
            $homeSkillGroups = $skillGroupResult->fetch_all(MYSQLI_ASSOC);
        }

        /* -------------------------------------------------
           INDIVIDUAL SKILLS
        ------------------------------------------------- */

        $skillsResult = $homeDb->query(
            "SELECT
                id,
                group_id,
                skill_name,
                percentage,
                sort_order,
                status
             FROM home_skills
             WHERE status = 1
             ORDER BY group_id ASC, sort_order ASC, id ASC"
        );

        if ($skillsResult) {
            $homeSkills = $skillsResult->fetch_all(MYSQLI_ASSOC);
        }
    }

    /* =====================================================
       HOME FEATURED SECTION
    ===================================================== */

    if ($homeDb instanceof PDO) {
        $featuredSectionStmt = $homeDb->query(
            "SELECT
                id,
                section_label,
                small_title,
                description,
                button_text,
                button_link,
                status
             FROM home_featured_section
             WHERE status = 1
             ORDER BY id DESC
             LIMIT 1"
        );

        if ($featuredSectionStmt) {
            $homeFeaturedSection = $featuredSectionStmt->fetch(PDO::FETCH_ASSOC);
        }
    } elseif ($homeDb instanceof mysqli) {
        $featuredSectionResult = $homeDb->query(
            "SELECT
                id,
                section_label,
                small_title,
                description,
                button_text,
                button_link,
                status
             FROM home_featured_section
             WHERE status = 1
             ORDER BY id DESC
             LIMIT 1"
        );

        if ($featuredSectionResult) {
            $homeFeaturedSection = $featuredSectionResult->fetch_assoc();
        }
    }

    /* =====================================================
       HOME FEATURED PROJECTS
    ===================================================== */

    if ($homeDb instanceof PDO) {
        $featuredProjectStmt = $homeDb->query(
            "SELECT
                id,
                category_one,
                category_two,
                title,
                project_link,
                image,
                popup_link,
                popup_type,
                sort_order,
                status
             FROM home_featured_projects
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($featuredProjectStmt) {
            $homeFeaturedProjects = $featuredProjectStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } elseif ($homeDb instanceof mysqli) {
        $featuredProjectResult = $homeDb->query(
            "SELECT
                id,
                category_one,
                category_two,
                title,
                project_link,
                image,
                popup_link,
                popup_type,
                sort_order,
                status
             FROM home_featured_projects
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($featuredProjectResult) {
            $homeFeaturedProjects = $featuredProjectResult->fetch_all(MYSQLI_ASSOC);
        }
    }

    /* =====================================================
       HOME TESTIMONIALS SECTION
    ===================================================== */

    if (false && $homeDb instanceof PDO) {
        $testimonialSectionStmt = $homeDb->query(
            "SELECT
                section_label,
                small_title,
                heading,
                heading_highlight,
                description,
                status
             FROM home_testimonials_section
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($testimonialSectionStmt) {
            $homeTestimonialsSection = $testimonialSectionStmt->fetch(PDO::FETCH_ASSOC);
        }
    } elseif (false && $homeDb instanceof mysqli) {
        $testimonialSectionResult = $homeDb->query(
            "SELECT
                section_label,
                small_title,
                heading,
                heading_highlight,
                description,
                status
             FROM home_testimonials_section
             WHERE status = 1
             ORDER BY id ASC
             LIMIT 1"
        );

        if ($testimonialSectionResult) {
            $homeTestimonialsSection = $testimonialSectionResult->fetch_assoc();
        }
    }

    /* =====================================================
       HOME TESTIMONIALS
    ===================================================== */

    if (false && $homeDb instanceof PDO) {
        $testimonialStmt = $homeDb->query(
            "SELECT
                id,
                client_name,
                client_type,
                avatar,
                rating,
                review,
                link_text,
                link_url,
                sort_order,
                status
             FROM home_testimonials
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($testimonialStmt) {
            $homeTestimonials = $testimonialStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } elseif (false && $homeDb instanceof mysqli) {
        $testimonialResult = $homeDb->query(
            "SELECT
                id,
                client_name,
                client_type,
                avatar,
                rating,
                review,
                link_text,
                link_url,
                sort_order,
                status
             FROM home_testimonials
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($testimonialResult) {
            $homeTestimonials = $testimonialResult->fetch_all(MYSQLI_ASSOC);
        }
    }

    /* =====================================================
       HOME CLIENT LOGOS
    ===================================================== */

    if (false && $homeDb instanceof PDO) {
        $logoStmt = $homeDb->query(
            "SELECT name, image, link_url
             FROM home_client_logos
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($logoStmt) {
            $homeClientLogos = $logoStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } elseif (false && $homeDb instanceof mysqli) {
        $logoResult = $homeDb->query(
            "SELECT name, image, link_url
             FROM home_client_logos
             WHERE status = 1
             ORDER BY sort_order ASC, id ASC"
        );

        if ($logoResult) {
            $homeClientLogos = $logoResult->fetch_all(MYSQLI_ASSOC);
        }
    }
} catch (Throwable $e) {
    /*
     * Keep the website running even if
     * database data is unavailable.
     */

    $homeSliders = [];
    $homeAbout = null;
    $homeAboutFeatures = [];
    $homeFacts = [];
    $homeFactsSection = null;
    $homeExperienceSection = null;
    $homeExperiences = [];
    $homeVideoSection = null;
    $homeProcessSection = null;
    $homeProcessSteps = [];
    $homeEducationSection = null;
    $homeEducations = [];
    $homeSkillsSection = null;
    $homeSkillGroups = [];
    $homeSkills = [];
    $homeFeaturedProjects = [];
    $homeFeaturedSection = null;
    $homeTestimonials = [];
    $homeCtaSection = null;
    $homeClientLogos = [];
    $homeTestimonialsSection = null;
}

/* =========================================================
   ESCAPE FUNCTION
========================================================= */

function home_esc($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* =========================================================
   PAGE SETUP
========================================================= */

$pageTitle = 'Tonmoy - Personal Portfolio';
$bodyClass = 'page-home';
$activePage = 'home';
require __DIR__ . '/includes/layout-top.php';
?>

        <h1 class="visually-hidden">Tonmoy - Personal Portfolio</h1>

        <!-- Section index -->
        <nav class="page-index" data-page-index aria-label="Sections on this page">
            <ul>
                <li><a href="#sec1" class="is-current">Projects</a></li>
                <li><a href="#sec2">About</a></li>
                <?php if ($homeExperienceSection): ?><li><a href="#sec3">Experience</a></li><?php endif; ?>
                <li><a href="#sec4">Education</a></li>
                <li><a href="#sec5">Skills</a></li>
                <?php if ($homeFeaturedSection): ?><li><a href="#sec6">Work</a></li><?php endif; ?>
            </ul>
        </nav>

        <!-- Hero slider -->
        <section class="hero" id="sec1" data-hero aria-roledescription="carousel" aria-label="Selected projects">
            <div class="hero__slides">
                <?php if (!empty($homeSliders)): ?>
                    <?php foreach ($homeSliders as $sliderIndex => $slider): ?>
                        <?php $sliderLink = $slider['project_link'] ?: 'portfolio.php'; ?>
                        <article class="slide<?= $sliderIndex === 0 ? ' is-active' : '' ?>" data-slide aria-roledescription="slide" aria-label="<?= ($sliderIndex + 1) . ' of ' . count($homeSliders) ?>">
                            <div class="slide__bg" style="<?= site_bg_style($slider['image']) ?>"></div>
                            <div class="slide__body wrap">
                                <?php if (!empty($slider['category_one']) || !empty($slider['category_two'])): ?>
                                    <ul class="chips">
                                        <?php if (!empty($slider['category_one'])): ?><li><?= home_esc($slider['category_one']) ?></li><?php endif; ?>
                                        <?php if (!empty($slider['category_two'])): ?><li><?= home_esc($slider['category_two']) ?></li><?php endif; ?>
                                    </ul>
                                <?php endif; ?>

                                <h2 class="slide__title">
                                    <a href="<?= home_esc($sliderLink) ?>"><?= home_esc($slider['title']) ?></a>
                                </h2>

                                <a href="<?= home_esc($sliderLink) ?>" class="btn">
                                    View project <i class="fa-solid fa-arrow-right-long" aria-hidden="true"></i>
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <article class="slide is-active" data-slide>
                        <div class="slide__bg"></div>
                        <div class="slide__body wrap">
                            <ul class="chips"><li>Web development</li><li>Responsive design</li></ul>
                            <h2 class="slide__title"><a href="portfolio.php">Personal portfolio</a></h2>
                            <a href="portfolio.php" class="btn">View project <i class="fa-solid fa-arrow-right-long" aria-hidden="true"></i></a>
                        </div>
                    </article>
                <?php endif; ?>
            </div>

            <?php if (count($homeSliders) > 1): ?>
                <div class="hero__controls wrap">
                    <div class="counter" aria-live="polite">
                        <span data-current>01</span><span class="slash" aria-hidden="true"></span><span data-total><?= str_pad((string)count($homeSliders), 2, '0', STR_PAD_LEFT) ?></span>
                    </div>
                    <div class="hero__progress" aria-hidden="true"><span></span></div>
                    <button class="arrow-btn" type="button" data-prev aria-label="Previous project">
                        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                    </button>
                    <button class="arrow-btn" type="button" data-next aria-label="Next project">
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </button>
                </div>
            <?php endif; ?>

            <a href="#sec2" class="scroll-cue">Scroll</a>
        </section>

        <!-- About -->
        <section class="sec" id="sec2">
            <div class="rail" aria-hidden="true"><span class="slash"></span>About</div>
            <div class="wrap about">
                <div class="about__media">
                    <div class="frame">
                        <img src="<?= home_esc($homeAbout['image'] ?? 'images/logo.png') ?>" alt="<?= home_esc($homeAbout['small_title'] ?? 'About me') ?>" loading="lazy">
                    </div>
                </div>

                <div class="about__body">
                    <?php if ($homeAbout): ?>
                        <p class="about__kicker"><?= home_esc($homeAbout['small_title'] ?? 'About Me') ?></p>

                        <?php
                        $aboutHeading = home_esc($homeAbout['heading'] ?? '');

                        $aboutHeading = str_replace(
                            'and technology',
                            '<span class="hl">and technology</span>',
                            $aboutHeading
                        );
                        ?>
                        <h2><?= $aboutHeading ?></h2>

                        <div class="about__text">
                            <p><?= nl2br(home_esc($homeAbout['description'] ?? '')) ?></p>
                        </div>

                        <?php if (!empty($homeAboutFeatures)): ?>
                            <ul class="feature-grid" role="list">
                                <?php foreach ($homeAboutFeatures as $feature): ?>
                                    <li class="feature">
                                        <span class="icon-tile"><i class="<?= home_esc($feature['icon'] ?? '') ?>" aria-hidden="true"></i></span>
                                        <div>
                                            <h3><?= home_esc($feature['title'] ?? '') ?></h3>
                                            <p><?= nl2br(home_esc($feature['description'] ?? '')) ?></p>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <div class="btn-row">
                            <a href="<?= home_esc($homeAbout['button_link'] ?? 'portfolio.php') ?>" class="btn"><?= home_esc($homeAbout['button_text'] ?? 'My Portfolio') ?></a>
                        </div>
                    <?php else: ?>
                        <h2>About information is not added yet.</h2>
                        <div class="about__text"><p>Add it from the admin panel under Portfolio Home.</p></div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- Facts -->
        <?php if ($homeFactsSection || !empty($homeFacts)): ?>
            <section class="split split--media-right" aria-label="Facts">
                <div class="split__body">
                    <span class="tag">Facts</span>
                    <?php if ($homeFactsSection): ?>
                        <?php
                            $factsHeading = $homeFactsSection['heading'] ?? '';

                            // Allow only <br> from database heading
                            $factsHeading = strip_tags($factsHeading, '<br>');

                            // Highlight the word "Facts"
                            $factsHeading = preg_replace(
                                '/\bFacts\b/i',
                                '<span class="hl">Facts</span>',
                                $factsHeading
                            );
                        ?>
                        <h2><?= $factsHeading ?></h2>
                        <p><?= nl2br(home_esc($homeFactsSection['description'] ?? '')) ?></p>
                    <?php endif; ?>

                    <?php if (!empty($homeFacts)): ?>
                        <dl class="stats">
                            <?php foreach ($homeFacts as $fact): ?>
                                <?php
                                $factValue = trim((string)($fact['value'] ?? '0'));
                                $factMatch = [];
                                $factCountable = preg_match('/^(\d{1,9})(\D{0,6})$/', $factValue, $factMatch) === 1;
                                ?>
                                <div class="stat">
                                    <dt class="stat__label"><?= home_esc($fact['title'] ?? '') ?></dt>
                                    <dd class="stat__num"<?php if ($factCountable): ?> data-count="<?= (int)$factMatch[1] ?>" data-suffix="<?= home_esc($factMatch[2]) ?>"<?php endif; ?>><?= home_esc($factValue) ?></dd>
                                </div>
                            <?php endforeach; ?>
                        </dl>
                    <?php endif; ?>
                </div>
                <div class="split__media" style="<?= site_bg_style(!empty($homeFactsSection['background_image']) ? $homeFactsSection['background_image'] : '') ?>"></div>
            </section>
        <?php endif; ?>

        <!-- Experience -->
        <?php if ($homeExperienceSection): ?>
            <section class="sec" id="sec3">
                <div class="rail" aria-hidden="true"><span class="slash"></span><?= home_esc($homeExperienceSection['section_label'] ?? 'Experience') ?></div>
                <div class="wrap">
                    <header class="sec-head">
                        <?php
                        $experienceHeading = home_esc($homeExperienceSection['heading'] ?? '');

                        $experienceHeading = preg_replace(
                            '/\bStory\b/i',
                            '<span class="hl">Story</span>',
                            $experienceHeading
                        );
                        ?>
                        <h2 class="sec-head__title"><?= $experienceHeading ?></h2>
                        <?php if (!empty($homeExperienceSection['small_title'])): ?>
                            <p class="sec-head__deck"><?= home_esc($homeExperienceSection['small_title']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($homeExperienceSection['description'])): ?>
                            <p class="sec-head__text"><?= nl2br(home_esc($homeExperienceSection['description'])) ?></p>
                        <?php endif; ?>
                    </header>

                    <?php if (!empty($homeExperiences)): ?>
                        <ol class="timeline timeline--three">
                            <?php foreach ($homeExperiences as $experienceIndex => $experience): ?>
                                <?php
                                $responsibilities = preg_split(
                                    '/\r\n|\r|\n/',
                                    trim($experience['responsibilities'] ?? '')
                                );
                                $responsibilities = array_filter(array_map('trim', $responsibilities), 'strlen');
                                ?>
                                <li class="tl-item">
                                    <div class="tl-meta">
                                        <span class="icon-tile"><i class="<?= home_esc($experience['icon'] ?: 'fa-solid fa-briefcase') ?>" aria-hidden="true"></i></span>
                                        <div>
                                            <span class="tl-step"><?= str_pad((string)($experienceIndex + 1), 2, '0', STR_PAD_LEFT) ?></span>
                                            <h3><?= nl2br(home_esc($experience['company'])) ?></h3>
                                            <span class="tl-meta__sub"><?= home_esc($experience['period']) ?></span>
                                        </div>
                                    </div>

                                    <?php if (!empty($experience['image'])): ?>
                                        <div class="tl-media frame">
                                            <img src="<?= home_esc($experience['image']) ?>" alt="<?= home_esc($experience['company']) ?>" loading="lazy">
                                        </div>
                                    <?php else: ?>
                                        <div></div>
                                    <?php endif; ?>

                                    <div class="tl-body">
                                        <h4><?= nl2br(home_esc($experience['job_title'])) ?></h4>
                                        <p><?= nl2br(home_esc($experience['description'])) ?></p>

                                        <?php if (!empty($responsibilities)): ?>
                                            <ul class="ticks">
                                                <?php foreach ($responsibilities as $responsibility): ?>
                                                    <li><?= home_esc($responsibility) ?></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>

                                        <?php if (!empty($experience['details_link'])): ?>
                                            <a href="<?= home_esc($experience['details_link']) ?>" class="text-link">
                                                <?= home_esc($experience['details_text'] ?: 'Details') ?>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>

                    <?php if (!empty($homeExperienceSection['resume_text'])): ?>
                        <div class="btn-row">
                            <a href="<?= home_esc($homeExperienceSection['resume_link'] ?: '#') ?>" class="btn">
                                <i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i>
                                <?= home_esc($homeExperienceSection['resume_text']) ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- Video -->
        <?php if ($homeVideoSection): ?>
            <section class="sec sec--tint">
                <div class="wrap video-band">
                    <div class="frame">
                        <img src="<?= home_esc($homeVideoSection['image'] ?: 'images/logo.png') ?>" alt="" loading="lazy">
                        <?php if (!empty($homeVideoSection['video_link'])): ?>
                            <a class="play-btn" href="<?= home_esc($homeVideoSection['video_link']) ?>" data-lightbox aria-label="Play video: <?= home_esc($homeVideoSection['heading']) ?>">
                                <i class="fa-solid fa-play" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                    </div>

                    <div>
                        <h2><?= home_esc($homeVideoSection['heading']) ?></h2>
                        <p><?= nl2br(home_esc($homeVideoSection['description'])) ?></p>

                        <?php if (!empty($homeVideoSection['button_text'])): ?>
                            <div class="btn-row">
                                <a href="<?= home_esc($homeVideoSection['button_link'] ?: '#') ?>" class="btn"><?= home_esc($homeVideoSection['button_text']) ?></a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <!-- Process -->
        <?php if ($homeProcessSection): ?>
            <section class="sec">
                <div class="rail" aria-hidden="true"><span class="slash"></span><?= home_esc($homeProcessSection['section_label'] ?? 'Process') ?></div>
                <div class="wrap">
                    <header class="sec-head">
                        <h2 class="sec-head__title">
                            <?= home_esc($homeProcessSection['heading'] ?? '') ?>
                            <?php if (!empty($homeProcessSection['heading_highlight'])): ?>
                                <span class="hl"><?= home_esc($homeProcessSection['heading_highlight']) ?></span>
                            <?php endif; ?>
                        </h2>
                        <?php if (!empty($homeProcessSection['small_title'])): ?>
                            <p class="sec-head__deck"><?= home_esc($homeProcessSection['small_title']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($homeProcessSection['description'])): ?>
                            <p class="sec-head__text"><?= nl2br(home_esc($homeProcessSection['description'])) ?></p>
                        <?php endif; ?>
                    </header>

                    <?php if (!empty($homeProcessSteps)): ?>
                        <ol class="steps" style="--cols: <?= min(4, max(1, count($homeProcessSteps))) ?>">
                            <?php foreach ($homeProcessSteps as $processIndex => $processStep): ?>
                                <li class="step">
                                    <span class="step__num" aria-hidden="true"><?= str_pad((string)($processIndex + 1), 2, '0', STR_PAD_LEFT) ?></span>
                                    <span class="icon-tile"><i class="<?= home_esc($processStep['icon'] ?? '') ?>" aria-hidden="true"></i></span>
                                    <h3><?= home_esc($processStep['title'] ?? '') ?></h3>
                                    <?php if (!empty($processStep['small_title'])): ?>
                                        <h4><?= home_esc($processStep['small_title']) ?></h4>
                                    <?php endif; ?>
                                    <p><?= nl2br(home_esc($processStep['description'] ?? '')) ?></p>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>

                    <?php if (!empty($homeProcessSection['service_text']) || !empty($homeProcessSection['service_button_text'])): ?>
                        <div class="inline-cta">
                            <?php if (!empty($homeProcessSection['service_text'])): ?>
                                <h3><?= home_esc($homeProcessSection['service_text']) ?></h3>
                            <?php endif; ?>
                            <?php if (!empty($homeProcessSection['service_button_text'])): ?>
                                <a href="<?= home_esc($homeProcessSection['service_link'] ?: 'services.php') ?>" class="btn">
                                    <?= home_esc($homeProcessSection['service_button_text']) ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- Education -->
        <section class="sec" id="sec4">
            <div class="rail" aria-hidden="true"><span class="slash"></span><?= home_esc($homeEducationSection['section_label'] ?? 'Education') ?></div>
            <div class="wrap">
                <header class="sec-head">
                    <h2 class="sec-head__title">
                        <?= home_esc($homeEducationSection['heading'] ?? 'My Educational') ?>
                        <?php if (!empty($homeEducationSection['heading_highlight'])): ?>
                            <span class="hl"><?= home_esc($homeEducationSection['heading_highlight']) ?></span>
                        <?php endif; ?>
                    </h2>
                    <p class="sec-head__deck"><?= home_esc($homeEducationSection['small_title'] ?? 'Academic Background') ?></p>
                    <p class="sec-head__text">
                        <?= nl2br(home_esc($homeEducationSection['description'] ?? 'My academic qualifications and educational achievements.')) ?>
                    </p>
                </header>

                <?php if (!empty($homeEducations)): ?>
                    <ol class="timeline timeline--two">
                        <?php foreach ($homeEducations as $educationIndex => $education): ?>
                            <li class="tl-item">
                                <div class="tl-meta">
                                    <span class="icon-tile"><i class="<?= home_esc($education['icon'] ?: 'fa-solid fa-graduation-cap') ?>" aria-hidden="true"></i></span>
                                    <div>
                                        <span class="tl-step"><?= str_pad((string)($educationIndex + 1), 2, '0', STR_PAD_LEFT) ?></span>
                                        <h3><?= home_esc($education['qualification'] ?? '') ?></h3>
                                        <?php if (!empty($education['period'])): ?>
                                            <span class="tl-meta__sub"><?= home_esc($education['period']) ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($education['location'])): ?>
                                            <span class="tl-meta__sub"><?= home_esc($education['location']) ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($education['extra_value'])): ?>
                                            <span class="tl-meta__sub"><?= home_esc($education['extra_value']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="tl-body">
                                    <h4><?= home_esc($education['institution'] ?? '') ?></h4>
                                    <?php if (!empty($education['description'])): ?>
                                        <p><?= nl2br(home_esc($education['description'])) ?></p>
                                    <?php endif; ?>

                                    <?php if (!empty($education['details_text'])): ?>
                                        <?php
                                        $educationDetails = preg_split(
                                            '/\r\n|\r|\n/',
                                            trim($education['details_text'])
                                        );
                                        ?>
                                        <ul class="ticks">
                                            <?php foreach ($educationDetails as $detail): ?>
                                                <?php $detail = trim($detail); ?>
                                                <?php if ($detail !== ''): ?>
                                                    <li><?= home_esc($detail) ?></li>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </div>
        </section>

        <!-- Skills intro -->
        <?php if ($homeSkillsSection): ?>
            <section class="split split--media-left" id="sec5">
                <div class="split__media" style="<?= site_bg_style($homeSkillsSection['image'] ?? '') ?>"></div>
                <div class="split__body">
                    <span class="tag"><?= home_esc($homeSkillsSection['small_title'] ?: 'Skills') ?></span>
                    <?php
                    $skillsHeading = home_esc($homeSkillsSection['heading'] ?? '');
                    $skillsHighlight = home_esc($homeSkillsSection['heading_highlight'] ?? '');

                    if ($skillsHighlight !== '' && stripos($skillsHeading, $skillsHighlight) !== false) {
                        $skillsHeading = preg_replace(
                            '/' . preg_quote($skillsHighlight, '/') . '/i',
                            '<span class="hl">' . $skillsHighlight . '</span>',
                            $skillsHeading,
                            1
                        );

                        $skillsHeading = preg_replace(
                            '/\s+AND\s+/i',
                            ' AND<br>',
                            $skillsHeading,
                            1
                        );
                    }
                    ?>
                    <h2><?= $skillsHeading ?></h2>
                    <?php if (!empty($homeSkillsSection['description'])): ?>
                        <p><?= nl2br(home_esc($homeSkillsSection['description'])) ?></p>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- Skill groups -->
        <?php
        $skillsByGroup = [];

        foreach ($homeSkills as $skill) {
            $groupId = (int)($skill['group_id'] ?? 0);

            if (!isset($skillsByGroup[$groupId])) {
                $skillsByGroup[$groupId] = [];
            }

            $skillsByGroup[$groupId][] = $skill;
        }
        ?>
        <?php if (!empty($homeSkillGroups)): ?>
            <section class="sec"<?= $homeSkillsSection ? '' : ' id="sec5"' ?>>
                <div class="rail" aria-hidden="true"><span class="slash"></span>Skills</div>
                <div class="wrap">
                    <?php foreach ($homeSkillGroups as $groupIndex => $group): ?>
                        <?php
                        $groupId = (int)($group['id'] ?? 0);
                        $groupName = $group['group_name'] ?? '';
                        $groupDescription = $group['description'] ?? '';
                        $layoutType = strtolower(trim($group['layout_type'] ?? 'pie'));
                        $groupNumber = $group['group_number'] ?? ($groupIndex + 1);
                        $groupSkills = $skillsByGroup[$groupId] ?? [];
                        ?>

                        <?php if (empty($groupSkills)): ?>
                            <?php continue; ?>
                        <?php endif; ?>

                        <div class="skill-group">
                            <div class="skill-group__head">
                                <span class="skill-group__num"><?= str_pad((string)$groupNumber, 2, '0', STR_PAD_LEFT) ?></span>
                                <h3><?= home_esc($groupName) ?></h3>
                                <?php if ($groupDescription !== ''): ?>
                                    <p><?= home_esc($groupDescription) ?></p>
                                <?php endif; ?>
                            </div>

                            <?php if ($layoutType === 'bar'): ?>
                                <ul class="bars" data-reveal>
                                    <?php foreach ($groupSkills as $skill): ?>
                                        <?php $percentage = max(0, min(100, (int)$skill['percentage'])); ?>
                                        <li class="bar">
                                            <div class="bar__top">
                                                <span><?= home_esc($skill['skill_name']) ?></span>
                                                <span><?= $percentage ?>%</span>
                                            </div>
                                            <div class="bar__track" role="presentation">
                                                <div class="bar__fill" style="--p: <?= $percentage ?>%"></div>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <ul class="rings" data-reveal>
                                    <?php foreach ($groupSkills as $skill): ?>
                                        <?php $percentage = max(0, min(100, (int)$skill['percentage'])); ?>
                                        <li class="ring">
                                            <svg viewBox="0 0 120 120" aria-hidden="true">
                                                <circle class="ring__track" cx="60" cy="60" r="52" pathLength="100"></circle>
                                                <circle class="ring__fill" cx="60" cy="60" r="52" pathLength="100" style="--p: <?= $percentage ?>"></circle>
                                            </svg>
                                            <div class="ring__value"><?= $percentage ?>%</div>
                                            <h4><?= home_esc($skill['skill_name']) ?></h4>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- Featured projects -->
        <?php if ($homeFeaturedSection): ?>
            <section class="sec sec--tint" id="sec6">
                <div class="wrap featured">
                    <div class="featured__intro">
                        <?php if (!empty($homeFeaturedSection['small_title'])): ?>
                            <h2><?= home_esc($homeFeaturedSection['small_title']) ?></h2>
                        <?php endif; ?>
                        <?php if (!empty($homeFeaturedSection['description'])): ?>
                            <p><?= nl2br(home_esc($homeFeaturedSection['description'])) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($homeFeaturedSection['button_text'])): ?>
                            <a href="<?= home_esc($homeFeaturedSection['button_link'] ?: 'portfolio.php') ?>" class="btn">
                                <?= home_esc($homeFeaturedSection['button_text']) ?>
                            </a>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($homeFeaturedProjects)): ?>
                        <div class="carousel" data-carousel>
                            <ul class="carousel__track" data-track role="list" tabindex="0" aria-label="Featured projects">
                                <?php foreach ($homeFeaturedProjects as $project): ?>
                                    <?php
                                    $projectLink = !empty($project['project_link']) ? $project['project_link'] : 'portfolio.php';
                                    $popupType = strtolower(trim($project['popup_type'] ?? 'image'));

                                    /* Image popup uses the project image, video popup uses the saved video link. */
                                    $popupLink = ($popupType === 'video')
                                        ? ($project['popup_link'] ?? '')
                                        : ($project['image'] ?? '');
                                    ?>
                                    <li class="card">
                                        <div class="frame">
                                            <?php if (!empty($project['image'])): ?>
                                                <img src="<?= home_esc($project['image']) ?>" alt="<?= home_esc($project['title'] ?? 'Featured project') ?>" loading="lazy">
                                            <?php endif; ?>
                                            <?php if (!empty($popupLink)): ?>
                                                <a href="<?= home_esc($popupLink) ?>" class="zoom-btn" data-lightbox data-alt="<?= home_esc($project['title'] ?? '') ?>" aria-label="<?= $popupType === 'video' ? 'Play video' : 'Enlarge image' ?>: <?= home_esc($project['title'] ?? '') ?>">
                                                    <i class="fa-solid <?= $popupType === 'video' ? 'fa-play' : 'fa-expand' ?>" aria-hidden="true"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                        <div class="card__body">
                                            <h3><a href="<?= home_esc($projectLink) ?>"><?= home_esc($project['title'] ?? '') ?></a></h3>
                                            <?php if (!empty($project['category_one']) || !empty($project['category_two'])): ?>
                                                <ul class="chips">
                                                    <?php if (!empty($project['category_one'])): ?><li><?= home_esc($project['category_one']) ?></li><?php endif; ?>
                                                    <?php if (!empty($project['category_two'])): ?><li><?= home_esc($project['category_two']) ?></li><?php endif; ?>
                                                </ul>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>

                            <div class="carousel__nav">
                                <div class="counter"><span data-current>01</span><span class="slash" aria-hidden="true"></span><span data-total><?= str_pad((string)count($homeFeaturedProjects), 2, '0', STR_PAD_LEFT) ?></span></div>
                                <button class="arrow-btn" type="button" data-prev aria-label="Previous project"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></button>
                                <button class="arrow-btn" type="button" data-next aria-label="Next project"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- Testimonials: switched off in the data loader above. Change `false &&` there and here to turn them back on. -->
        <?php if (false && !empty($homeTestimonialsSection)): ?>
            <section class="sec" id="sec7">
                <div class="rail" aria-hidden="true"><span class="slash"></span><?= home_esc($homeTestimonialsSection['section_label']) ?></div>
                <div class="wrap">
                    <header class="sec-head">
                        <h2 class="sec-head__title">
                            <?= home_esc($homeTestimonialsSection['heading']) ?>
                            <span class="hl"><?= home_esc($homeTestimonialsSection['heading_highlight']) ?></span>
                        </h2>
                        <p class="sec-head__deck"><?= home_esc($homeTestimonialsSection['small_title']) ?></p>
                        <p class="sec-head__text"><?= home_esc($homeTestimonialsSection['description']) ?></p>
                    </header>

                    <?php if (!empty($homeTestimonials)): ?>
                        <div class="carousel" data-carousel style="--item: min(90%, 520px); --gap: 20px;">
                            <ul class="carousel__track" data-track role="list" tabindex="0" aria-label="Testimonials">
                                <?php foreach ($homeTestimonials as $testimonial): ?>
                                    <?php
                                    $reviewLink = trim((string)($testimonial['link_url'] ?? '#'));
                                    if (
                                        $reviewLink !== '#' &&
                                        !preg_match('~^https?://[^\s]+$~i', $reviewLink) &&
                                        !preg_match('~^(?!/)[a-zA-Z0-9_./?#=&%-]+$~', $reviewLink)
                                    ) {
                                        $reviewLink = '#';
                                    }
                                    $stars = max(1, min(5, (int)$testimonial['rating']));
                                    ?>
                                    <li class="widget">
                                        <p aria-label="<?= $stars ?> out of 5 stars" style="color:var(--gold)">
                                            <?= str_repeat('<i class="fa-solid fa-star" aria-hidden="true"></i>', $stars) ?>
                                        </p>
                                        <blockquote class="article-text"><p>"<?= home_esc($testimonial['review']) ?>"</p></blockquote>
                                        <div class="feature">
                                            <img src="<?= home_esc($testimonial['avatar']) ?>" alt="" width="48" height="48" style="width:48px;height:48px;object-fit:cover">
                                            <div>
                                                <h3><?= home_esc($testimonial['client_name']) ?></h3>
                                                <p><?= home_esc($testimonial['client_type']) ?></p>
                                            </div>
                                        </div>
                                        <?php if (!empty($testimonial['link_text'])): ?>
                                            <a href="<?= home_esc($reviewLink) ?>" class="text-link"><?= home_esc($testimonial['link_text']) ?></a>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <div class="carousel__nav">
                                <button class="arrow-btn" type="button" data-prev aria-label="Previous review"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></button>
                                <button class="arrow-btn" type="button" data-next aria-label="Next review"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($homeClientLogos)): ?>
                        <ul class="chips" style="margin-top:48px;gap:24px">
                            <?php foreach ($homeClientLogos as $logo): ?>
                                <?php
                                $clientLink = trim((string)($logo['link_url'] ?? '#'));
                                if (
                                    $clientLink !== '#' &&
                                    !preg_match('~^https?://[^\s]+$~i', $clientLink) &&
                                    !preg_match('~^(?!/)[a-zA-Z0-9_./?#=&%-]+$~', $clientLink)
                                ) {
                                    $clientLink = '#';
                                }
                                ?>
                                <li style="border:0;padding:0">
                                    <a href="<?= home_esc($clientLink) ?>" target="_blank" rel="noopener noreferrer">
                                        <img src="<?= home_esc($logo['image']) ?>" alt="<?= home_esc($logo['name']) ?>" style="height:48px;width:auto">
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php require __DIR__ . '/includes/cta.php'; ?>
    </main>

    <?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/layout-bottom.php'; ?>
