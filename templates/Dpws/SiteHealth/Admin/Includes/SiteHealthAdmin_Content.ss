<div class="cms-content flexbox-area-grow fill-height site-health $BaseCSSClasses" data-layout-type="border" data-pjax-fragment="Content">

	<div class="cms-content-header north vertical-align-items">
		<div class="cms-content-header-info flexbox-area-grow vertical-align-items">
			<% include SilverStripe\\Admin\\CMSBreadcrumbs %>
		</div>
	</div>

	<div class="cms-content-fields center ui-widget-content cms-panel-padded fill-height flexbox-area-grow" data-layout-type="border">
		<div class="site-health__panel">

			<% with $Dashboard %>
				<section class="site-health__dashboard">
					<div class="site-health__dashboard-head">
						<div class="site-health__heading">
							<h1 class="site-health__title"><%t Dpws\SiteHealth\Admin\SiteHealthAdmin.TITLE 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.TITLE' %></h1>
							<span class="site-health__checked">
								<%t Dpws\SiteHealth\Admin\SiteHealthAdmin.LAST_CHECKED 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.LAST_CHECKED' %> $GeneratedAt
							</span>
						</div>
						<span class="site-health__pill site-health__pill--$RatingClass">$RatingLabel</span>
					</div>

					<div class="site-health__cards">
						<div class="site-health__card">
							<div class="site-health__card-title"><%t Dpws\SiteHealth\Admin\SiteHealthAdmin.CARD_OVERALL 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.CARD_OVERALL' %></div>
							<div class="site-health__card-value site-health__value--$RatingClass">$Score / 100</div>
							<div class="site-health__card-note site-health__value--$RatingClass">$RatingLabel</div>
						</div>
						<div class="site-health__card">
							<div class="site-health__card-title"><%t Dpws\SiteHealth\Admin\SiteHealthAdmin.CARD_PASSED 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.CARD_PASSED' %></div>
							<div class="site-health__card-value">$Passed / $Total</div>
						</div>
						<div class="site-health__card">
							<div class="site-health__card-title"><%t Dpws\SiteHealth\Admin\SiteHealthAdmin.CARD_WARNINGS 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.CARD_WARNINGS' %></div>
							<div class="site-health__card-value site-health__value--$WarningsClass">$Warnings</div>
						</div>
						<div class="site-health__card">
							<div class="site-health__card-title"><%t Dpws\SiteHealth\Admin\SiteHealthAdmin.CARD_CRITICAL 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.CARD_CRITICAL' %></div>
							<div class="site-health__card-value site-health__value--$CriticalClass">$Critical</div>
						</div>
					</div>

					<% if $Categories %>
						<h2 class="site-health__section-title"><%t Dpws\SiteHealth\Admin\SiteHealthAdmin.CATEGORIES 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.CATEGORIES' %></h2>
						<ul class="site-health__categories">
							<% loop $Categories %>
								<li class="site-health__category" data-category="$Key.ATT">
									<div class="site-health__category-row">
										<span class="site-health__category-name">$Title</span>
										<span class="site-health__category-score site-health__value--$Class">$Score%</span>
										<span class="site-health__category-issues"><%t Dpws\SiteHealth\Admin\SiteHealthAdmin.ISSUES 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.ISSUES' %>: $Issues</span>
									</div>
									<div class="site-health__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="$Score" aria-label="$Title.ATT">
										<span class="site-health__bar-fill site-health__bar-fill--$Class" style="width: {$Score}%"></span>
									</div>
								</li>
							<% end_loop %>
						</ul>
					<% end_if %>
				</section>
			<% end_with %>

			<% loop $Groups %>
				<details class="site-health__group site-health__group--$Status"<% if $Open %> open<% end_if %>>
					<summary class="site-health__group-title">
						$Title <span class="site-health__count">$Count</span>
					</summary>

					<% loop $Results %>
						<div class="site-health__result site-health__result--$Status" data-check="$Check.ATT">
							<h3 class="site-health__label">
								$Label
								<% if $Badge %><span class="site-health__badge">$Badge</span><% end_if %>
							</h3>
							<% if $Description %><p class="site-health__description">$Description</p><% end_if %>
							<% if $Details %>
								<ul class="site-health__details">
									<% loop $Details %><li>$Text</li><% end_loop %>
								</ul>
							<% end_if %>
							<% if $Actions %>
								<ul class="site-health__actions">
									<% loop $Actions %>
										<li><a href="$Url.ATT" target="_blank" rel="noopener noreferrer">$Title</a></li>
									<% end_loop %>
								</ul>
							<% end_if %>
						</div>
					<% end_loop %>
				</details>
			<% end_loop %>

		</div>
	</div>

</div>
