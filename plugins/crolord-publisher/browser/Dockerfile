FROM mcr.microsoft.com/playwright:v1.58.2-noble@sha256:6446946a1d9fd62d9ae501312a2d76a43ee688542b21622056a372959b65d63d
WORKDIR /opt/crolord
ENV NODE_PATH=/opt/crolord/node_modules CROLORD_BROWSER_DATA=/data
RUN apt-get update && apt-get install -y --no-install-recommends xvfb xauth && rm -rf /var/lib/apt/lists/*
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund && mkdir -p /data && chown pwuser:pwuser /data && chmod 700 /data
COPY core.cjs driver.cjs worker.cjs launcher.cjs check.cjs ./
USER pwuser
ENTRYPOINT ["xvfb-run", "-a", "node", "/opt/crolord/launcher.cjs"]
