FROM rust:1-bookworm AS build
WORKDIR /build
COPY Cargo.toml Cargo.lock ./
COPY src src
COPY public public
COPY templates templates
RUN cargo test --locked --release && cargo build --locked --release

FROM debian:bookworm-slim
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates fonts-dejavu-core wget && rm -rf /var/lib/apt/lists/* \
 && mkdir -p /var/lib/pulse && chown www-data:www-data /var/lib/pulse
COPY --from=build /build/target/release/pulse /usr/local/bin/pulse
USER www-data
ENV PULSE_BIND=0.0.0.0:8000 DB_DATABASE=/var/lib/pulse/database.sqlite
EXPOSE 8000
ENTRYPOINT ["/usr/local/bin/pulse"]
