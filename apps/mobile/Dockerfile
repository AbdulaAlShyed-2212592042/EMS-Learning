FROM ghcr.io/cirruslabs/flutter:3.35.5

WORKDIR /workspace/apps/mobile

COPY pubspec.yaml pubspec.lock ./
RUN flutter pub get --enforce-lockfile

COPY . .

CMD ["flutter", "test"]
