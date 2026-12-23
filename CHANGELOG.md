# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.8.2](https://github.com/xaas-hub/docker-php/compare/v0.8.1...v0.8.2) (2026-12-23)

### Documentation

* **readme:** correct what the weekly rebuild refreshes ([88f20fd](https://github.com/xaas-hub/docker-php/commit/88f20fdb4cec0fa41e2040929167d0d55bd8c29e))

## [0.8.1](https://github.com/xaas-hub/docker-php/compare/v0.8.0...v0.8.1) (2026-12-23)

### Bug Fixes

* constrain redis to the 6.x stable releases ([f82627a](https://github.com/xaas-hub/docker-php/commit/f82627ae06052eb216fbac284d9b2e260e3d9123))

## [0.8.0](https://github.com/xaas-hub/docker-php/compare/v0.7.3...v0.8.0) (2026-12-21)

### Features

* add rsync to the image ([3f47417](https://github.com/xaas-hub/docker-php/commit/3f47417d4673180c468ae7629eb64c1448c2736a))

## [0.7.3](https://github.com/xaas-hub/docker-php/compare/v0.7.2...v0.7.3) (2026-12-20)

### Bug Fixes

* **check:** fit the listen queue warning to the pm mode ([e90417b](https://github.com/xaas-hub/docker-php/commit/e90417b528883c106fe34dc87014dd1ff079778f))

## [0.7.2](https://github.com/xaas-hub/docker-php/compare/v0.7.1...v0.7.2) (2026-12-20)

### Bug Fixes

* **check:** tell FPM spawn delay from pool saturation ([7f5712e](https://github.com/xaas-hub/docker-php/commit/7f5712ec628a730c132b65008c6ab8db5bf4af01))

## [0.7.1](https://github.com/xaas-hub/docker-php/compare/v0.7.0...v0.7.1) (2026-12-19)

### Bug Fixes

* **check:** compare the interned strings buffer with its setting ([70b30c0](https://github.com/xaas-hub/docker-php/commit/70b30c0b79da9219ac3c07e10862e88621755d86))

## [0.7.0](https://github.com/xaas-hub/docker-php/compare/v0.6.0...v0.7.0) (2026-12-19)

### Features

* add docker-php-check sizing command ([7b3046d](https://github.com/xaas-hub/docker-php/commit/7b3046d000a2cbbe6a92b2f2dea49bf141f1e1cd))

## [0.6.0](https://github.com/xaas-hub/docker-php/compare/v0.5.0...v0.6.0) (2026-11-04)

### Features

* add subversion for Composer packages with no dist ([078bd08](https://github.com/xaas-hub/docker-php/commit/078bd082c2d72e4ded687f8fc565e4b56cdf8c3d))

### Documentation

* mount the crontab directory for Supercronic ([3b6829d](https://github.com/xaas-hub/docker-php/commit/3b6829d8d673f02f065fffd0705a6ea797319f29))

## [0.5.0](https://github.com/xaas-hub/docker-php/compare/v0.4.0...v0.5.0) (2026-10-30)

### Features

* add procps for signalling Supercronic ([ff96a5a](https://github.com/xaas-hub/docker-php/commit/ff96a5a7e27973d6b6fb6d0eb9b26fea1de788cb))

## [0.4.0](https://github.com/xaas-hub/docker-php/compare/v0.3.0...v0.4.0) (2026-10-23)

### Features

* add maxminddb to the optional extensions ([3a03737](https://github.com/xaas-hub/docker-php/commit/3a03737a1cee552d67ce396a2c04d19fe6b5443a))

### Bug Fixes

* **php:** turn session upload progress off by default ([c6f0bb2](https://github.com/xaas-hub/docker-php/commit/c6f0bb2b88a7725f45464a9826fa4eb4402f8eb7))

## [0.3.0](https://github.com/xaas-hub/docker-php/compare/v0.2.1...v0.3.0) (2026-10-23)

### Features

* add optionals extensions ([5d94fcf](https://github.com/xaas-hub/docker-php/commit/5d94fcfc69b58b1f20ab5ff8d95e5ec58aadc70f))

## [0.2.1](https://github.com/xaas-hub/docker-php/compare/v0.2.0...v0.2.1) (2026-10-22)

### Documentation

* **readme:** point to docker-php-legacy for end-of-life PHP branches ([6fbb112](https://github.com/xaas-hub/docker-php/commit/6fbb1125c6a629ce8ac505d8dc03cbdf50cea9db))

## [0.2.0](https://github.com/xaas-hub/docker-php/compare/v0.1.4...v0.2.0) (2026-10-22)

### Features

* add soap to the optional extensions ([eca416b](https://github.com/xaas-hub/docker-php/commit/eca416bc28213a00f0779060b0b0c5ee50c7289a))

## [0.1.4](https://github.com/xaas-hub/docker-php/compare/v0.1.3...v0.1.4) (2026-10-22)

### Bug Fixes

* **php:** turn expose_php off by default ([0e57d62](https://github.com/xaas-hub/docker-php/commit/0e57d62101887dbc685096a899bb9d853f8092f3))

### Documentation

* **readme:** explain that empty PHP_INI_* and FPM_POOL_* values are written ([7b0fa9c](https://github.com/xaas-hub/docker-php/commit/7b0fa9ca243898b3c8c74eb75836d00bc621afd6))
* **readme:** recommend a cli worker for libvips ([02c6ec6](https://github.com/xaas-hub/docker-php/commit/02c6ec6551aec40fc93a7747f7f62c3771746531))

## [0.1.3](https://github.com/xaas-hub/docker-php/compare/v0.1.2...v0.1.3) (2026-10-21)

### Bug Fixes

* **build:** pass the GitHub token to Composer as http-basic ([d9ddbeb](https://github.com/xaas-hub/docker-php/commit/d9ddbeb2f9fb8c36bc329fb9e839e8550c354a17))

## [0.1.2](https://github.com/xaas-hub/docker-php/compare/v0.1.1...v0.1.2) (2026-10-21)

### Bug Fixes

* **build:** authenticate Composer against GitHub when installing wp-cli packages ([a1894aa](https://github.com/xaas-hub/docker-php/commit/a1894aa1a844f7d091b3ca2af2fa953ede57abfc))

## [0.1.1](https://github.com/xaas-hub/docker-php/compare/v0.1.0...v0.1.1) (2026-10-21)

### Documentation

* **readme:** list both registries ([5f67154](https://github.com/xaas-hub/docker-php/commit/5f671540e5a392615ba04c305e81973aa2b23560))

## [0.1.0](https://github.com/xaas-hub/docker-php/compare/v0.0.0...v0.1.0) (2026-10-21)

### Features

* initial release ([12f9bfa](https://github.com/xaas-hub/docker-php/commit/12f9bfa84cc4928959b145530d5b6f5a0bb13d11))
