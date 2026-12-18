import { useTranslations } from "@/lib/translations";
import { usePortfolio } from "@/lib/portfolio";
import Link from "@/components/ui/link";
import { ArrowUpRight } from "lucide-react";
import type { Locale } from "@/types/content";
import { href } from "@/lib/routes";
import { Portrait } from "@/components/media/portrait";
import { ProjectMedia } from "@/components/media/project-media";
import { Reveal } from "@/components/motion/reveal";
import { Action, ContactBand, SectionHeading } from "@/components/ui/common";
// "En ce moment": three short, admin-editable lines that keep the home page current.
function NowSection({ locale }: { locale: Locale }) {
    const t = useTranslations();
    const { profile } = usePortfolio();
    const lines = (
        [
            ["home_now_building", profile.now_building],
            ["home_now_learning", profile.now_learning],
            ["home_now_open", profile.now_open],
        ] as const
    ).filter(([, text]) => text?.[locale]?.trim());
    if (!lines.length) return null;
    return (
        <section className="wrap now-section" aria-labelledby="now-title">
            <h2 id="now-title" className="eyebrow">
                {t("home_now_title")}
            </h2>
            <dl>
                {lines.map(([label, text]) => (
                    <Reveal key={label} sequence="timeline">
                        <dt>{t(label)}</dt>
                        <dd>{text?.[locale]}</dd>
                    </Reveal>
                ))}
            </dl>
        </section>
    );
}
export function Home({ locale }: { locale: Locale }) {
    const t = useTranslations();
    const { profile, journeyNotes, projects, publications, activities } =
        usePortfolio();
    const selected = projects.filter((p) => p.featured);
    const publication = publications[0],
        activity = activities[0];
    return (
        <>
            <section className="hero wrap">
                <div className="hero-name">
                    <span>{profile.name}</span>
                    <span>{t("features_profile_home_01")}</span>
                </div>
                <div className="hero-layout">
                    <div className="hero-copy">
                        <div className="hero-title-reveal">
                            <h1>
                                <span className="hero-first-line">
                                    {profile.hero_title[locale].split("\n")[0]}
                                </span>{" "}
                                <span>
                                    {profile.hero_title[locale].split("\n")[1]}{" "}
                                    <br />
                                    {profile.hero_title[locale]
                                        .split("\n")
                                        .slice(2)
                                        .join(" ")}
                                </span>
                            </h1>
                        </div>
                        <p className="hero-fields">
                            {t("features_profile_home_05")} <br />
                            {t("features_profile_home_06")}
                        </p>
                    </div>
                    <div className="hero-portrait">
                        <Portrait locale={locale} priority />
                    </div>
                    <div className="hero-details">
                        <p className="hero-intro">
                            {profile.introduction[locale]}
                        </p>
                        <div className="actions">
                            <Action to={href(locale, "projects")}>
                                {t("features_profile_home_08")}
                            </Action>
                            <Action secondary to={href(locale, "about")}>
                                {t("features_profile_home_09")}
                            </Action>
                        </div>
                    </div>
                </div>
                <div className="hero-baseline">
                    <span>{t("features_profile_home_10")}</span>
                    <span className="signature-line">
                        {t("features_profile_home_11")}
                        <i />
                        {t("features_profile_home_12")}
                        <i />
                        {t("features_profile_home_13")}
                        <span>↳</span>
                    </span>
                </div>
            </section>
            <NowSection locale={locale} />
            <section className="section wrap">
                <SectionHeading
                    number="01"
                    title={t("features_profile_home_14")}
                >
                    <Link className="text-link" href={href(locale, "projects")}>
                        {t("features_profile_home_15")}
                        <ArrowUpRight size={18} />
                    </Link>
                </SectionHeading>
                <div className="selected-projects">
                    {selected.map((p, i) => (
                        <Reveal
                            key={p.id}
                            sequence="project"
                            className={`selected-project selected-${i}`}
                        >
                            <Link
                                className="project-image-link"
                                href={href(locale, "projects", p.slug)}
                                aria-label={`${t("features_profile_home_16")} ${p.title[locale]}`}
                            >
                                <ProjectMedia
                                    id={p.id}
                                    title={p.title[locale]}
                                    media={p.media}
                                    locale={locale}
                                />
                            </Link>
                            <div className="selected-caption">
                                <div>
                                    {p.stage?.[locale] && (
                                        <span className="stage-badge">
                                            {p.stage[locale]}
                                        </span>
                                    )}
                                    <h3>
                                        <Link
                                            href={href(
                                                locale,
                                                "projects",
                                                p.slug,
                                            )}
                                        >
                                            {p.title[locale]}
                                            <ArrowUpRight size={23} />
                                        </Link>
                                    </h3>
                                </div>
                                <p>{p.shortDescription[locale]}</p>
                            </div>
                        </Reveal>
                    ))}
                </div>
                <div className="universe">
                    <p className="eyebrow">{t("features_profile_home_19")}</p>
                    {projects
                        .filter((p) => !p.featured)
                        .map((p) => {
                            return (
                                <Link
                                    key={p.id}
                                    href={href(locale, "projects", p.slug)}
                                >
                                    {p.title[locale]}
                                    <ArrowUpRight size={16} />
                                </Link>
                            );
                        })}
                </div>
            </section>
            <section className="section wrap journey-preview">
                <Reveal kind="mask">
                    <p className="eyebrow">
                        02 / {t("features_profile_home_24")}
                    </p>
                    <h2>
                        {t("features_profile_home_25")}
                        <br />
                        <span className="accent">
                            {t("features_profile_home_26")}
                        </span>
                    </h2>
                    <p className="lead">{t("features_profile_home_27")}</p>
                    <Action secondary to={href(locale, "about")}>
                        {t("features_profile_home_28")}
                    </Action>
                </Reveal>
                <div className="journey-notes">
                    {journeyNotes.map((note) => (
                        <Reveal
                            sequence="timeline"
                            key={note.title.fr}
                            className={note.current ? "now-note" : undefined}
                        >
                            <span>{note.label[locale]}</span>
                            <h3>{note.title[locale]}</h3>
                            <p>{note.description[locale]}</p>
                        </Reveal>
                    ))}
                </div>
            </section>
            {(publication || activity) && (
                <section className="section wrap journal-preview">
                    <SectionHeading
                        number="03"
                        title={t("features_profile_home_29")}
                    />
                    <div className="journal-columns">
                        {publication && (
                            <div>
                                <span className="eyebrow">
                                    {t("features_profile_home_30")}
                                </span>
                                <h3>
                                    <Link
                                        href={href(
                                            locale,
                                            "publications",
                                            publication.slug,
                                        )}
                                    >
                                        {publication.title}
                                        <ArrowUpRight />
                                    </Link>
                                </h3>
                                <p>{publication.description}</p>
                            </div>
                        )}
                        {activity && (
                            <div>
                                <span className="eyebrow">
                                    {t("features_profile_home_31")}
                                </span>
                                <h3>
                                    <Link
                                        href={href(
                                            locale,
                                            "activities",
                                            activity.slug,
                                        )}
                                    >
                                        {activity.title[locale]}
                                        <ArrowUpRight />
                                    </Link>
                                </h3>
                                <p>{activity.description[locale]}</p>
                            </div>
                        )}
                    </div>
                </section>
            )}
            <ContactBand locale={locale} />
        </>
    );
}
