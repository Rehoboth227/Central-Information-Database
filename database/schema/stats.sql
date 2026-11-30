-- cis_stats: anonymous totals only. No NIN, name or identifier is ever stored here.

CREATE TABLE stat_snapshots (
    id            bigserial PRIMARY KEY,
    taken_at      timestamptz NOT NULL DEFAULT now(),
    min_cell_size smallint NOT NULL DEFAULT 10,
    note          text
);

-- Small-group rule enforced by the database itself: a total under 10 people cannot be stored.
CREATE TABLE stat_counts (
    snapshot_id  bigint NOT NULL REFERENCES stat_snapshots(id),
    node         text NOT NULL CHECK (node IN ('lagos', 'osun', 'fct', 'all')),
    lga          text NOT NULL DEFAULT 'ALL',
    dimension    text NOT NULL,
    category     text NOT NULL,
    count        integer NOT NULL CHECK (count >= 10),
    PRIMARY KEY (snapshot_id, node, lga, dimension, category)
);
