FROM gotenberg/gotenberg:8

USER root

RUN apt-get update && apt-get install -y --no-install-recommends \
    fontconfig \
    fonts-noto-core \
    && fc-cache -f -v \
    && rm -rf /var/lib/apt/lists/*

USER gotenberg
