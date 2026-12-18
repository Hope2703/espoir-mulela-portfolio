import { useAdminTranslation } from "@/lib/admin-translations";
import { usePage } from "@inertiajs/react";
import { useState } from "react";
import Link from "@/components/ui/link";
import type { SharedProps } from "@/types/page";
type Row = { path?: string; label?: string; views: number };
type Point = { label: string; title: string; value: number };
type Day = { date: string; visitors: number; views: number };
type Month = {
    month: string;
    visitors: number;
    views: number;
    messages: number;
};

// Single-series bars in the accent colour; the table keeps every value readable without hover.
function BarChart({
    title,
    caption,
    points,
    unit,
}: {
    title: string;
    caption: string;
    points: Point[];
    unit: string;
}) {
    const a = useAdminTranslation();
    const [active, setActive] = useState<number | null>(null);
    const max = Math.max(1, ...points.map((p) => p.value));
    const width = 600,
        height = 160,
        gap = 2,
        slot = (width - gap * (points.length - 1)) / points.length,
        // Few months would otherwise give slabs: cap the bar and centre it in its slot.
        bar = Math.min(slot, 40);
    const shown = active === null ? null : points[active];
    return (
        <section className="admin-panel admin-chart">
            <div className="admin-chart-heading">
                <h2>{title}</h2>
                <p aria-live="polite">
                    {shown ? (
                        <>
                            <strong>{shown.value}</strong>{" "}
                            {a(shown.value > 1 ? unit : unit.replace(/s$/, ""))}{" "}
                            · {shown.title}
                        </>
                    ) : (
                        caption
                    )}
                </p>
            </div>
            <svg
                viewBox={`0 0 ${width} ${height + 22}`}
                role="img"
                aria-label={title}
                onMouseLeave={() => setActive(null)}
            >
                <line
                    x1="0"
                    x2={width}
                    y1={height}
                    y2={height}
                    className="chart-baseline"
                />
                {points.map((p, i) => {
                    const h = p.value
                        ? Math.max(4, (p.value / max) * height)
                        : 0;
                    const x = i * (slot + gap) + (slot - bar) / 2,
                        r = Math.min(4, bar / 2, h);
                    return (
                        <g key={p.title} onMouseEnter={() => setActive(i)}>
                            <rect
                                x={i * (slot + gap)}
                                y="0"
                                width={slot + gap}
                                height={height}
                                fill="transparent"
                            />
                            {h > 0 && (
                                <path
                                    className={
                                        active === i
                                            ? "chart-bar active"
                                            : "chart-bar"
                                    }
                                    d={`M${x},${height}V${height - h + r}q0,-${r} ${r},-${r}h${bar - 2 * r}q${r},0 ${r},${r}V${height}Z`}
                                />
                            )}
                            {(i === 0 ||
                                i === points.length - 1 ||
                                points.length <= 12) && (
                                <text
                                    x={x + bar / 2}
                                    y={height + 16}
                                    textAnchor={
                                        points.length > 12
                                            ? i === 0
                                                ? "start"
                                                : "end"
                                            : "middle"
                                    }
                                    className="chart-label"
                                >
                                    {p.label}
                                </text>
                            )}
                        </g>
                    );
                })}
            </svg>
            <details className="admin-details">
                <summary>{a("Voir les données")}</summary>
                <table className="admin-table">
                    <tbody>
                        {points.map((p) => (
                            <tr key={p.title}>
                                <th scope="row">{p.title}</th>
                                <td>{p.value}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </details>
        </section>
    );
}
type Message = {
    id: number;
    name: string;
    subject: string;
    read_at: string | null;
};
export default function Page({
    daily,
    monthly,
    since,
    stats,
    pages,
    topProjects,
    messages,
}: {
    daily: Day[];
    monthly: Month[];
    since: {
        startedAt: string | null;
        visitors: number;
        views: number;
        messages: number;
    };
    stats: {
        visitors: Record<string, number>;
        projects: number;
        publications: number;
        activities: number;
        unread: number;
    };
    pages: Row[];
    topProjects: Row[];
    messages: Message[];
}) {
    const a = useAdminTranslation();
    const { auth, locale } = usePage<SharedProps>().props;
    const tag = locale === "en" ? "en-GB" : "fr-FR";
    const day = (d: string, options: Intl.DateTimeFormatOptions) =>
        new Date(d + "T12:00:00").toLocaleDateString(tag, options);
    const cards = [
        ["Visiteurs aujourd’hui", stats.visitors["1"]],
        ["Visiteurs 7 jours", stats.visitors["7"]],
        ["Visiteurs 30 jours", stats.visitors["30"]],
        ["Projets publiés", stats.projects],
        ["Publications publiées", stats.publications],
        ["Activités publiées", stats.activities],
        ["Messages non lus", stats.unread],
    ];
    return (
        <>
            <p className="eyebrow">{a("VUE D’ENSEMBLE")}</p>
            <h1>
                {a("Bonjour")} {auth.user?.name.split(" ")[0]}
            </h1>
            <div className="stats-grid">
                {cards.map(([label, value]) => (
                    <article className="admin-panel" key={String(label)}>
                        <p>{a(String(label))}</p>
                        <strong>{value}</strong>
                    </article>
                ))}
            </div>
            <section className="admin-panel admin-since">
                <h2>
                    {since.startedAt
                        ? a("Depuis le") +
                          " " +
                          day(since.startedAt, {
                              day: "numeric",
                              month: "long",
                              year: "numeric",
                          })
                        : a("Depuis la mise en ligne")}
                </h2>
                <dl>
                    {(
                        [
                            ["Visiteurs", since.visitors],
                            ["Pages vues", since.views],
                            ["Messages reçus", since.messages],
                        ] as const
                    ).map(([label, value]) => (
                        <div key={label}>
                            <dt>{a(label)}</dt>
                            <dd>{value}</dd>
                        </div>
                    ))}
                </dl>
            </section>
            <BarChart
                title={a("Visiteurs par jour")}
                caption={a("30 derniers jours · survolez une barre")}
                unit="visiteurs"
                points={daily.map((d) => ({
                    label: day(d.date, { day: "numeric", month: "short" }),
                    title: day(d.date, {
                        weekday: "long",
                        day: "numeric",
                        month: "long",
                    }),
                    value: d.visitors,
                }))}
            />
            {monthly.length > 0 && (
                <BarChart
                    title={a("Visiteurs par mois")}
                    caption={a("Depuis la mise en ligne")}
                    unit="visiteurs"
                    points={monthly.map((m) => ({
                        label: day(m.month + "-01", { month: "short" }),
                        title:
                            day(m.month + "-01", {
                                month: "long",
                                year: "numeric",
                            }) +
                            " · " +
                            m.views +
                            " " +
                            a("pages vues") +
                            " · " +
                            m.messages +
                            " " +
                            a("messages"),
                        value: m.visitors,
                    }))}
                />
            )}
            <div className="admin-columns">
                {[
                    ["Pages les plus consultées", pages],
                    ["Top projets", topProjects],
                ].map(([label, rows]) => (
                    <section className="admin-panel" key={String(label)}>
                        <h2>{a(String(label))}</h2>
                        {(rows as Row[]).length ? (
                            <ul className="metric-list">
                                {(rows as Row[]).map((r, i) => (
                                    <li key={i}>
                                        <span>{r.path ?? r.label}</span>
                                        <strong>{r.views}</strong>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p>{a("Aucune donnée pour le moment.")}</p>
                        )}
                    </section>
                ))}
                <section className="admin-panel">
                    <h2>{a("Derniers messages")}</h2>
                    {messages.length ? (
                        <ul className="metric-list">
                            {messages.map((m) => (
                                <li key={m.id}>
                                    <Link href={"/admin/messages/" + m.id}>
                                        {m.subject}
                                        <small>{m.name}</small>
                                    </Link>
                                    {!m.read_at && (
                                        <span className="accent">●</span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p>{a("Aucun message.")}</p>
                    )}
                </section>
            </div>
        </>
    );
}
