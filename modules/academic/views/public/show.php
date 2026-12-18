<?php

use Core\Session;
use Core\View;
use Modules\Academic\Controllers\PublicResearchController;
use Modules\Academic\Services\PublicationLookup;

/** รายละเอียดผลงาน (สาธารณะ) · PDPA: ไม่มีข้อมูลผู้เรียนในหน้านี้ */
/** @var array $pub */
/** @var string $url */
/** @var array<string, array> $files ไฟล์ PDF ที่เผยแพร่ (main | manual, report) */
/** @var array{text: string, html: string} $citation */
/** @var array $related */
/** @var string|null $youtube */
/** @var string $qr */
/** @var array $contact ['question' => string, 'token' => string] */

$id = (int) $pub['id'];
$base = '/research/' . $id;
$licence = PublicationLookup::licence((string) $pub['licence']);
$innovation = $pub['doc_type'] === 'innovation';
$labels = PublicationLookup::labels((string) $pub['doc_type']);
$keywords = array_values(array_filter(explode(', ', (string) $pub['keywords'])));
$objectives = array_values(array_filter(array_map('trim', explode("\n", (string) $pub['objectives'])), 'strlen'));
$size = static fn (int $b): string => $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : number_format(max(1, (int) round($b / 1024))) . ' KB';
$shareUrl = rawurlencode($url);
$shareText = rawurlencode((string) $pub['title']);
$oldInput = Session::getFlash('old', []);
$oldInput = is_array($oldInput) ? $oldInput : [];
$old = static fn (string $k): string => is_scalar($oldInput[$k] ?? null) ? (string) $oldInput[$k] : '';
$images = array_values(array_filter($pub['media'], static fn (array $m): bool => $m['kind'] === 'image'));
$infographics = array_values(array_filter($pub['media'], static fn (array $m): bool => $m['kind'] === 'infographic'));
?>
<nav aria-label="breadcrumb">
  <ol class="breadcrumb small mb-2">
    <li class="breadcrumb-item"><a href="<?= e(url('/')) ?>">หน้าแรก</a></li>
    <li class="breadcrumb-item"><a href="<?= e(url('/research')) ?>">คลังงานวิจัยและนวัตกรรม</a></li>
    <li class="breadcrumb-item"><a href="<?= e(url('/research?category=' . rawurlencode((string) $pub['public_category']))) ?>"><?= e($pub['category_label']) ?></a></li>
    <li class="breadcrumb-item active" aria-current="page">รายละเอียด</li>
  </ol>
</nav>

<article class="row g-3" lang="th">
  <div class="col-12 col-xl-8">
    <div class="card shadow-sm mb-3">
      <div class="card-body p-4">
        <div class="d-flex flex-wrap gap-1 mb-2">
          <span class="badge rounded-pill text-bg-primary"><?= e($pub['category_label']) ?></span>
          <span class="badge rounded-pill text-bg-light border"><?= e($pub['type_name']) ?></span>
          <?php if ($pub['is_featured']): ?><span class="badge rounded-pill text-bg-info"><i class="bi bi-star-fill me-1" aria-hidden="true"></i>ผลงานเด่น</span><?php endif; ?>
        </div>
        <h1 class="h3 mb-2"><?= e($pub['title']) ?></h1>
        <?php if ($pub['title_en']): ?><p class="lead fs-5 text-body-secondary mb-3" lang="en"><?= e($pub['title_en']) ?></p><?php endif; ?>
        <?php if ($pub['award_text']): ?>
          <div class="alert alert-warning py-2 d-flex align-items-center gap-2"><i class="bi bi-trophy-fill" aria-hidden="true"></i><span><span class="visually-hidden">รางวัลที่ได้รับ: </span><?= e($pub['award_text']) ?></span></div>
        <?php endif; ?>

        <dl class="row small mb-3">
          <dt class="col-sm-4 col-lg-3">ผู้วิจัย / ผู้จัดทำ</dt>
          <dd class="col-sm-8 col-lg-9"><?= e($pub['owner_name']) ?></dd>
          <dt class="col-sm-4 col-lg-3">หน่วยงาน</dt><dd class="col-sm-8 col-lg-9"><?= e((string) Core\Setting::get('org.name', config('app.org'))) ?></dd>
          <dt class="col-sm-4 col-lg-3">ภาคเรียน / ปีการศึกษา</dt><dd class="col-sm-8 col-lg-9"><?= e($pub['term_label']) ?></dd>
          <?php if ($pub['disabilities'] !== []): ?>
            <dt class="col-sm-4 col-lg-3">กลุ่มเป้าหมาย</dt><dd class="col-sm-8 col-lg-9"><?= e(implode(', ', $pub['disabilities'])) ?></dd>
          <?php endif; ?>
          <dt class="col-sm-4 col-lg-3">เผยแพร่เมื่อ</dt><dd class="col-sm-8 col-lg-9"><time datetime="<?= e(date('Y-m-d', strtotime((string) $pub['published_at']))) ?>"><?= e(thai_date((string) $pub['published_at'], false, true)) ?></time></dd>
        </dl>

        <?php if ($pub['cover_path']): ?>
          <img src="<?= e(url($base . '/cover')) ?>" alt="<?= e($pub['cover_alt'] ?: $pub['title']) ?>" class="research-hero-cover mb-3" decoding="async">
        <?php endif; ?>

        <?php foreach ($files as $fkey => $f): $named = $fkey !== 'main'; ?>
          <div class="d-flex flex-wrap align-items-center gap-2<?= $named ? ' mb-2' : '' ?>">
            <?php if ($named): ?><span class="fw-semibold small w-100"><i class="bi bi-file-earmark-pdf text-danger me-1" aria-hidden="true"></i><?= e($f['label']) ?></span><?php endif; ?>
            <a href="<?= e(url(PublicResearchController::fileUrl($id, $fkey, true))) ?>" class="btn btn-primary" target="_blank" rel="noopener"><i class="bi bi-book me-1" aria-hidden="true"></i>อ่านออนไลน์<span class="visually-hidden"><?= $named ? ' ' . e($f['label']) : '' ?> (เปิดในแท็บใหม่)</span></a>
            <a href="<?= e(url(PublicResearchController::fileUrl($id, $fkey, false))) ?>" class="btn btn-outline-primary" download><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>ดาวน์โหลด PDF<span class="visually-hidden"><?= $named ? ' ' . e($f['label']) : '' ?></span> <span class="small">(<?= e($size((int) $f['size_bytes'])) ?>)</span></a>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <section class="card shadow-sm mb-3" aria-labelledby="h-abstract">
      <div class="card-body p-4">
        <h2 class="h5" id="h-abstract"><?= $innovation ? e($labels['abstract_th']) : 'บทคัดย่อ' ?></h2>
        <div class="research-prose mb-3"><?= e((string) $pub['abstract_th']) ?></div>
        <?php if ($pub['abstract_en'] && $innovation): ?>
          <h2 class="h5" id="h-abstract-en"><?= e($labels['abstract_en']) ?></h2>
          <div class="research-prose mb-3"><?= e((string) $pub['abstract_en']) ?></div>
        <?php elseif ($pub['abstract_en']): ?>
          <h2 class="h5" id="h-abstract-en" lang="en">Abstract</h2>
          <div class="research-prose-en mb-3" lang="en"><?= e((string) $pub['abstract_en']) ?></div>
        <?php endif; ?>
        <?php if ($keywords !== []): ?>
          <h3 class="h6">คำสำคัญ</h3>
          <ul class="list-inline mb-0">
            <?php foreach ($keywords as $k): ?>
              <li class="list-inline-item mb-1"><a href="<?= e(url('/research?q=' . rawurlencode($k))) ?>" class="badge rounded-pill text-bg-secondary text-decoration-none"><?= e($k) ?></a></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </section>

    <?php if ($objectives !== []): ?>
      <section class="card shadow-sm mb-3" aria-labelledby="h-objectives">
        <div class="card-body p-4">
          <h2 class="h5" id="h-objectives">วัตถุประสงค์</h2>
          <ol class="mb-0">
            <?php foreach ($objectives as $o): ?><li><?= e((string) preg_replace('/^\s*(\d+[.)]|[-•*])\s*/u', '', $o)) ?></li><?php endforeach; ?>
          </ol>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($pub['summary_plain']): ?>
      <section class="card shadow-sm mb-3 border-primary-subtle" aria-labelledby="h-summary">
        <div class="card-body p-4">
          <h2 class="h5" id="h-summary"><i class="bi bi-chat-square-heart me-1" aria-hidden="true"></i>สรุปผลแบบเข้าใจง่าย</h2>
          <div class="research-prose mb-0"><?= e((string) $pub['summary_plain']) ?></div>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($youtube !== null || $pub['media'] !== []): ?>
      <section class="card shadow-sm mb-3" aria-labelledby="h-media">
        <div class="card-body p-4">
          <h2 class="h5" id="h-media">สื่อประกอบ</h2>
          <?php if ($youtube !== null): ?>
            <div class="ratio ratio-16x9 ratio-video mb-3">
              <iframe src="https://www.youtube-nocookie.com/embed/<?= e($youtube) ?>" title="วิดีโอประกอบ: <?= e($pub['title']) ?>" loading="lazy"
                      allow="accelerometer; encrypted-media; gyroscope; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
            </div>
          <?php endif; ?>
          <?php foreach (['อินโฟกราฟิก' => $infographics, 'ภาพประกอบ' => $images] as $label => $list): if ($list === []) continue; ?>
            <h3 class="h6"><?= e($label) ?></h3>
            <div class="row g-2 research-gallery mb-2">
              <?php foreach ($list as $m): ?>
                <div class="col-6 col-md-4">
                  <figure class="mb-0">
                    <a href="<?= e(url($base . '/media/' . (int) $m['id'])) ?>" target="_blank" rel="noopener"><img src="<?= e(url($base . '/media/' . (int) $m['id'])) ?>" alt="<?= e($m['alt_text']) ?>" loading="lazy" decoding="async" width="<?= (int) $m['width'] ?>" height="<?= (int) $m['height'] ?>"></a>
                    <figcaption class="small text-body-secondary mt-1"><?= e($m['alt_text']) ?></figcaption>
                  </figure>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>

    <section class="card shadow-sm mb-3" aria-labelledby="h-cite">
      <div class="card-body p-4">
        <h2 class="h5" id="h-cite">การอ้างอิง (APA 7th)</h2>
        <p class="citation-box mb-2" id="citation-apa" data-copy-value="<?= e($citation['text']) ?>"><?= $citation['html'] ?></p>
        <button type="button" class="btn btn-sm btn-outline-primary" data-copy-target="citation-apa"><i class="bi bi-clipboard me-1" aria-hidden="true"></i><span data-copy-label>คัดลอกการอ้างอิง</span></button>
        <h2 class="h6 mt-4">สัญญาอนุญาต</h2>
        <p class="mb-0 small">
          <?php if ($licence[2] !== ''): ?>
            <a href="<?= e($licence[2]) ?>" rel="license noopener" target="_blank" class="licence-badge"><i class="bi bi-badge-cc me-1" aria-hidden="true"></i><?= e($licence[0]) ?></a>
          <?php else: ?>
            <span class="licence-badge"><i class="bi bi-c-circle me-1" aria-hidden="true"></i><?= e($licence[0]) ?></span>
          <?php endif; ?>
          · <?= e($licence[3]) ?>
        </p>
      </div>
    </section>
  </div>

  <aside class="col-12 col-xl-4" aria-label="ข้อมูลเพิ่มเติม">
    <div class="card shadow-sm mb-3">
      <div class="card-body d-flex justify-content-around text-center">
        <div><div class="fs-4 fw-semibold"><?= number_format((int) $pub['view_count']) ?></div><div class="small text-body-secondary"><i class="bi bi-eye me-1" aria-hidden="true"></i>เข้าชม</div></div>
        <div><div class="fs-4 fw-semibold"><?= number_format((int) $pub['download_count']) ?></div><div class="small text-body-secondary"><i class="bi bi-download me-1" aria-hidden="true"></i>ดาวน์โหลด</div></div>
      </div>
    </div>

    <div class="card shadow-sm mb-3 share-tools">
      <div class="card-header"><i class="bi bi-share me-1" aria-hidden="true"></i>แชร์ผลงานนี้</div>
      <div class="card-body">
        <div class="d-flex flex-wrap gap-2 mb-3">
          <a class="btn btn-sm btn-outline-primary" href="https://www.facebook.com/sharer/sharer.php?u=<?= $shareUrl ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-facebook me-1" aria-hidden="true"></i>Facebook</a>
          <a class="btn btn-sm btn-outline-success" href="https://social-plugins.line.me/lineit/share?url=<?= $shareUrl ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-line me-1" aria-hidden="true"></i>LINE</a>
          <a class="btn btn-sm btn-outline-secondary" href="https://twitter.com/intent/tweet?url=<?= $shareUrl ?>&amp;text=<?= $shareText ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-twitter-x me-1" aria-hidden="true"></i>X</a>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-copy-text="<?= e($url) ?>"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i><span data-copy-label>คัดลอกลิงก์</span></button>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-native-share data-share-url="<?= e($url) ?>" data-share-title="<?= e($pub['title']) ?>" hidden><i class="bi bi-box-arrow-up me-1" aria-hidden="true"></i>แชร์</button>
        </div>
        <div class="d-flex align-items-center gap-3">
          <div class="research-qr"><?= $qr ?></div>
          <div class="small research-qr-actions">
            <p class="mb-2">สแกนเพื่อเปิดหน้านี้บนมือถือ</p>
            <a href="<?= e(url($base . '/qr')) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-qr-code me-1" aria-hidden="true"></i>ดาวน์โหลด QR (PNG)</a>
          </div>
        </div>
      </div>
    </div>

    <?php if ($related !== []): ?>
      <section class="card shadow-sm mb-3" aria-labelledby="h-related">
        <div class="card-header" id="h-related"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i>ผลงานที่เกี่ยวข้อง</div>
        <ul class="list-group list-group-flush">
          <?php foreach ($related as $r): ?>
            <li class="list-group-item">
              <a href="<?= e(url('/research/' . (int) $r['id'])) ?>" class="fw-semibold"><?= e($r['title']) ?></a>
              <div class="small text-body-secondary"><?= e($r['category_label']) ?> · <?= e($r['owner_name']) ?> · <?= e($r['year_name']) ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>

    <?php if (isset($contact)): ?>
      <?= View::render('academic::public/_contact', ['pub' => $pub, 'contact' => $contact, 'old' => $old], null) ?>
    <?php endif; ?>
  </aside>
</article>
