<?php

namespace App\Services\Admin;

use App\Exceptions\Admin\AdminDomainException;
use App\Models\AdminReleaseAcknowledgment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;

/**
 * Gerencia metadados versionados de releases administrativas (`resources/releases.json`),
 * ordenação SemVer 2.0.0 e persistência de ciência por administrador.
 *
 * Nunca realiza chamadas externas (GitHub API) nem executa comandos Git em requisições HTTP.
 */
class ReleaseService
{
    private const SEMVER_PATTERN = '/^v?(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-((?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)(?:\.(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*))*))?(?:\+([0-9a-zA-Z-]+(?:\.[0-9a-zA-Z-]+)*))?$/';

    /**
     * @var Collection<int, array{
     *     version: string,
     *     release_date: string,
     *     release_date_formatted: string,
     *     title: string,
     *     summary: string,
     *     highlights: list<string>,
     *     show_modal: bool,
     *     is_current: bool
     * }>|null
     */
    private ?Collection $memoizedReleases = null;

    private ?string $memoizedPath = null;

    public function __construct(
        private readonly ?string $customFilePath = null,
    ) {}

    /**
     * Retorna todas as releases validadas e ordenadas por SemVer decrescente (mais recente primeiro).
     *
     * @return Collection<int, array{
     *     version: string,
     *     release_date: string,
     *     release_date_formatted: string,
     *     title: string,
     *     summary: string,
     *     highlights: list<string>,
     *     show_modal: bool,
     *     is_current: bool
     * }>
     */
    public function all(): Collection
    {
        $path = $this->resolveFilePath();

        if ($this->memoizedReleases !== null && $this->memoizedPath === $path) {
            return $this->memoizedReleases;
        }

        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("Arquivo de releases não encontrado ou ilegível: [{$path}].");
        }

        $rawJson = (string) file_get_contents($path);

        try {
            $decoded = json_decode($rawJson, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Estrutura JSON inválida no arquivo de releases.', 0, $exception);
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('O arquivo de releases deve conter um objeto ou lista JSON válida.');
        }

        $declaredCurrent = null;
        if (array_key_exists('releases', $decoded)) {
            $entries = $decoded['releases'];
            if (isset($decoded['current_version'])) {
                if (! is_string($decoded['current_version']) || trim($decoded['current_version']) === '') {
                    throw new RuntimeException('Campo current_version inválido em releases.json.');
                }
                $declaredCurrent = self::normalizeVersion($decoded['current_version']);
            }
        } else {
            $entries = $decoded;
        }

        if (! is_array($entries) || $entries === []) {
            throw new RuntimeException('Nenhuma release declarada em releases.json.');
        }

        $seenVersions = [];
        $normalizedList = [];

        foreach ($entries as $index => $entry) {
            if (! is_array($entry)) {
                throw new RuntimeException("Entrada de release inválida na posição [{$index}].");
            }

            $normalized = $this->validateAndNormalizeEntry($entry, (int) $index);
            if (isset($seenVersions[$normalized['version']])) {
                throw new RuntimeException("Versão duplicada em releases.json: [{$normalized['version']}].");
            }

            $seenVersions[$normalized['version']] = true;
            $normalizedList[] = $normalized;
        }

        usort(
            $normalizedList,
            static fn (array $left, array $right): int => self::compareSemVer($right['version'], $left['version'])
        );

        $highestVersion = $normalizedList[0]['version'];

        if ($declaredCurrent !== null && $declaredCurrent !== $highestVersion) {
            throw new RuntimeException(
                "A versão vigente declarada [{$declaredCurrent}] diverge da maior versão SemVer [{$highestVersion}]."
            );
        }

        foreach ($normalizedList as $idx => $item) {
            $normalizedList[$idx]['is_current'] = $idx === 0;
        }

        $this->memoizedPath = $path;

        return $this->memoizedReleases = collect($normalizedList);
    }

    /**
     * @return array{
     *     version: string,
     *     release_date: string,
     *     release_date_formatted: string,
     *     title: string,
     *     summary: string,
     *     highlights: list<string>,
     *     show_modal: bool,
     *     is_current: bool
     * }
     */
    public function current(): array
    {
        /** @var array{version: string, release_date: string, release_date_formatted: string, title: string, summary: string, highlights: list<string>, show_modal: bool, is_current: bool} $first */
        $first = $this->all()->first();

        return $first;
    }

    public function currentVersion(): string
    {
        return $this->current()['version'];
    }

    /**
     * @return array{
     *     version: string,
     *     release_date: string,
     *     release_date_formatted: string,
     *     title: string,
     *     summary: string,
     *     highlights: list<string>,
     *     show_modal: bool,
     *     is_current: bool
     * }|null
     */
    public function find(string $version): ?array
    {
        if (! self::isValidSemVer($version)) {
            return null;
        }

        $target = self::normalizeVersion($version);

        return $this->all()->firstWhere('version', $target);
    }

    /**
     * @return list<string>
     */
    public function acknowledgedVersionsFor(User $admin): array
    {
        if (! $admin->isAdmin()) {
            return [];
        }

        return AdminReleaseAcknowledgment::query()
            ->where('user_id', $admin->id)
            ->pluck('version')
            ->map(static fn (mixed $v): string => is_string($v) && self::isValidSemVer($v) ? self::normalizeVersion($v) : '')
            ->filter(static fn (string $v): bool => $v !== '')
            ->values()
            ->all();
    }

    /**
     * Determina se o administrador possui uma release elegível (`show_modal = true`) ainda não reconhecida.
     *
     * Se múltiplas releases elegíveis foram ignoradas (ou no primeiro acesso ao módulo com histórico prévio),
     * retorna a release elegível mais recente e informa quantas atualizações anteriores também não foram lidas,
     * sem reexibir releases antigas após a confirmação da versão mais recente.
     *
     * @return array{
     *     release: array{
     *         version: string,
     *         release_date: string,
     *         release_date_formatted: string,
     *         title: string,
     *         summary: string,
     *         highlights: list<string>,
     *         show_modal: bool,
     *         is_current: bool
     *     },
     *     missed_count: int,
     *     missed_versions: list<string>
     * }|null
     */
    public function pendingModalPayloadFor(User $admin): ?array
    {
        if (! $admin->isAdmin()) {
            return null;
        }

        $acknowledged = $this->acknowledgedVersionsFor($admin);
        $acknowledgedFlip = array_fill_keys($acknowledged, true);

        $highestAcknowledged = null;
        foreach ($acknowledged as $ackVersion) {
            if ($highestAcknowledged === null || self::compareSemVer($ackVersion, $highestAcknowledged) > 0) {
                $highestAcknowledged = $ackVersion;
            }
        }

        $unseenModalReleases = $this->all()
            ->filter(static function (array $release) use ($acknowledgedFlip, $highestAcknowledged): bool {
                if (! $release['show_modal']) {
                    return false;
                }

                if (isset($acknowledgedFlip[$release['version']])) {
                    return false;
                }

                if ($highestAcknowledged !== null && self::compareSemVer($release['version'], $highestAcknowledged) <= 0) {
                    return false;
                }

                return true;
            })
            ->values();

        if ($unseenModalReleases->isEmpty()) {
            return null;
        }

        /** @var array{version: string, release_date: string, release_date_formatted: string, title: string, summary: string, highlights: list<string>, show_modal: bool, is_current: bool} $featured */
        $featured = $unseenModalReleases->first();

        /** @var list<string> $missedVersions */
        $missedVersions = $unseenModalReleases
            ->slice(1)
            ->pluck('version')
            ->values()
            ->all();

        return [
            'release' => $featured,
            'missed_count' => count($missedVersions),
            'missed_versions' => $missedVersions,
        ];
    }

    /**
     * Registra de forma idempotente a ciência da versão pelo administrador autenticado.
     */
    public function acknowledge(User $admin, string $rawVersion): AdminReleaseAcknowledgment
    {
        if (! $admin->isAdmin()) {
            throw new AdminDomainException('Apenas administradores podem registrar ciência de versões.');
        }

        $release = $this->find($rawVersion);
        if ($release === null) {
            throw new AdminDomainException('A versão informada não existe no histórico publicado.');
        }

        $normalizedVersion = $release['version'];

        return DB::transaction(function () use ($admin, $normalizedVersion): AdminReleaseAcknowledgment {
            $now = now();

            DB::table('admin_release_acknowledgments')->upsert(
                [
                    [
                        'user_id' => $admin->id,
                        'version' => $normalizedVersion,
                        'acknowledged_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                ],
                ['user_id', 'version'],
                ['updated_at'],
            );

            return AdminReleaseAcknowledgment::query()
                ->useWritePdo()
                ->where('user_id', $admin->id)
                ->where('version', $normalizedVersion)
                ->firstOrFail();
        }, attempts: 3);
    }

    public static function isValidSemVer(string $version): bool
    {
        return preg_match(self::SEMVER_PATTERN, trim($version)) === 1;
    }

    public static function normalizeVersion(string $version): string
    {
        $trimmed = trim($version);

        if (preg_match(self::SEMVER_PATTERN, $trimmed, $matches) !== 1) {
            throw new RuntimeException("Versão SemVer inválida: [{$version}].");
        }

        $core = "v{$matches[1]}.{$matches[2]}.{$matches[3]}";
        $preRelease = isset($matches[4]) && $matches[4] !== '' ? "-{$matches[4]}" : '';
        $build = isset($matches[5]) && $matches[5] !== '' ? "+{$matches[5]}" : '';

        return $core.$preRelease.$build;
    }

    /**
     * Compara duas versões segundo a especificação SemVer 2.0.0 (§11):
     * retorna < 0 se $left < $right, 0 se equivalentes em precedência, > 0 se $left > $right.
     */
    public static function compareSemVer(string $left, string $right): int
    {
        $a = self::parseSemVer($left);
        $b = self::parseSemVer($right);

        foreach (['major', 'minor', 'patch'] as $part) {
            if ($a[$part] !== $b[$part]) {
                return $a[$part] <=> $b[$part];
            }
        }

        if ($a['prerelease'] === [] && $b['prerelease'] === []) {
            return 0;
        }

        // Versão estável tem precedência maior do que pré-release de mesmo major.minor.patch
        if ($a['prerelease'] === []) {
            return 1;
        }

        if ($b['prerelease'] === []) {
            return -1;
        }

        $max = max(count($a['prerelease']), count($b['prerelease']));

        for ($i = 0; $i < $max; $i++) {
            if (! array_key_exists($i, $a['prerelease'])) {
                return -1;
            }

            if (! array_key_exists($i, $b['prerelease'])) {
                return 1;
            }

            $idA = $a['prerelease'][$i];
            $idB = $b['prerelease'][$i];

            if ($idA === $idB) {
                continue;
            }

            $isNumA = ctype_digit($idA);
            $isNumB = ctype_digit($idB);

            if ($isNumA && $isNumB) {
                return ((int) $idA) <=> ((int) $idB);
            }

            // Identificadores puramente numéricos têm menor precedência que alfanuméricos
            if ($isNumA !== $isNumB) {
                return $isNumA ? -1 : 1;
            }

            return strcmp($idA, $idB);
        }

        return 0;
    }

    /**
     * @return array{major: int, minor: int, patch: int, prerelease: list<string>}
     */
    private static function parseSemVer(string $version): array
    {
        if (preg_match(self::SEMVER_PATTERN, trim($version), $matches) !== 1) {
            throw new RuntimeException("Versão SemVer inválida para comparação: [{$version}].");
        }

        $preRelease = isset($matches[4]) && $matches[4] !== ''
            ? explode('.', $matches[4])
            : [];

        return [
            'major' => (int) $matches[1],
            'minor' => (int) $matches[2],
            'patch' => (int) $matches[3],
            'prerelease' => $preRelease,
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{
     *     version: string,
     *     release_date: string,
     *     release_date_formatted: string,
     *     title: string,
     *     summary: string,
     *     highlights: list<string>,
     *     show_modal: bool,
     *     is_current: bool
     * }
     */
    private function validateAndNormalizeEntry(array $entry, int $index): array
    {
        foreach (['version', 'release_date', 'title', 'summary', 'highlights', 'show_modal'] as $requiredKey) {
            if (! array_key_exists($requiredKey, $entry)) {
                throw new RuntimeException("Campo obrigatório [{$requiredKey}] ausente na release #{$index}.");
            }
        }

        if (! is_string($entry['version']) || ! self::isValidSemVer($entry['version'])) {
            throw new RuntimeException("Versão SemVer inválida na release #{$index}.");
        }

        $releaseDateRaw = is_string($entry['release_date']) ? trim($entry['release_date']) : '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $releaseDateRaw) !== 1) {
            throw new RuntimeException("Data inválida [{$releaseDateRaw}] na release #{$index}; use YYYY-MM-DD.");
        }

        $parsedDate = CarbonImmutable::createFromFormat('!Y-m-d', $releaseDateRaw);
        if (! $parsedDate instanceof CarbonImmutable || $parsedDate->format('Y-m-d') !== $releaseDateRaw) {
            throw new RuntimeException("Data inexistente [{$releaseDateRaw}] na release #{$index}.");
        }

        $title = is_string($entry['title']) ? trim($entry['title']) : '';
        $summary = is_string($entry['summary']) ? trim($entry['summary']) : '';

        if ($title === '' || $summary === '') {
            throw new RuntimeException("Título e resumo não podem ser vazios na release #{$index}.");
        }

        if (! is_array($entry['highlights']) || $entry['highlights'] === []) {
            throw new RuntimeException("A lista highlights deve conter ao menos um item na release #{$index}.");
        }

        $highlights = [];
        foreach ($entry['highlights'] as $highlight) {
            if (! is_string($highlight) || trim($highlight) === '') {
                throw new RuntimeException("Item inválido em highlights na release #{$index}.");
            }
            $highlights[] = trim($highlight);
        }

        if (! is_bool($entry['show_modal'])) {
            throw new RuntimeException("O campo show_modal deve ser booleano na release #{$index}.");
        }

        return [
            'version' => self::normalizeVersion($entry['version']),
            'release_date' => $releaseDateRaw,
            'release_date_formatted' => $parsedDate->format('d/m/Y'),
            'title' => $title,
            'summary' => $summary,
            'highlights' => $highlights,
            'show_modal' => $entry['show_modal'],
            'is_current' => false,
        ];
    }

    private function resolveFilePath(): string
    {
        if ($this->customFilePath !== null && $this->customFilePath !== '') {
            return $this->customFilePath;
        }

        return (string) config('store.releases_path', resource_path('releases.json'));
    }
}
