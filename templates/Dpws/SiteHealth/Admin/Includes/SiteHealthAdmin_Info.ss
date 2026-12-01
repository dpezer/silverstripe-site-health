<div class="site-health__info">
	<h1 class="site-health__title"><%t Dpws\SiteHealth\Admin\SiteHealthAdmin.INFO_TITLE 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.INFO_TITLE' %></h1>

	<p class="site-health__intro"><%t Dpws\SiteHealth\Admin\SiteHealthAdmin.INFO_INTRO 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.INFO_INTRO' %></p>
	<p class="site-health__intro"><%t Dpws\SiteHealth\Admin\SiteHealthAdmin.INFO_EXPORT_INTRO 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.INFO_EXPORT_INTRO' %></p>

	<div class="site-health__export">
		<button type="button" class="btn btn-outline-primary site-health__button" data-site-health-copy="site-health-export-text">
			<%t Dpws\SiteHealth\Admin\SiteHealthAdmin.COPY 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.COPY' %>
		</button>
		<a class="btn btn-outline-secondary site-health__button" href="$ExportLink.ATT" download>
			<%t Dpws\SiteHealth\Admin\SiteHealthAdmin.DOWNLOAD 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.DOWNLOAD' %>
		</a>
		<span class="site-health__copied" role="status" hidden><%t Dpws\SiteHealth\Admin\SiteHealthAdmin.COPIED 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.COPIED' %></span>
	</div>
	<textarea id="site-health-export-text" class="site-health__export-text" readonly hidden rows="12">$ExportText.XML</textarea>

	<% with $Clock %>
		<site-health-clock class="site-health__clock" data-server-time="$ServerTime" data-title="$Title.ATT" data-in-sync="$InSync.ATT" data-server-behind="$ServerBehind.ATT" data-server-ahead="$ServerAhead.ATT" data-hint="$Hint.ATT" data-browser="$Browser.ATT"></site-health-clock>
	<% end_with %>

	<% loop $InfoSections %>
		<details class="site-health__info-section" id="site-health-section-$Key.ATT">
			<summary class="site-health__info-title">
				$Label
				<% if $ShowCount %><span class="site-health__count">$Count</span><% end_if %>
			</summary>
			<% if $Description %><p class="site-health__description">$Description</p><% end_if %>
			<table class="site-health__table">
				<tbody>
					<% loop $Fields %>
						<tr data-field="$Key.ATT"<% if $Private %> class="site-health__row--private"<% end_if %>>
							<th scope="row">
								$Label
								<% if $Private %>
									<span class="site-health__private" title="<%t Dpws\SiteHealth\Admin\SiteHealthAdmin.PRIVATE_HINT 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.PRIVATE_HINT' %>"><%t Dpws\SiteHealth\Admin\SiteHealthAdmin.PRIVATE 'Dpws\\SiteHealth\\Admin\\SiteHealthAdmin.PRIVATE' %></span>
								<% end_if %>
							</th>
							<td>
								<% if $IsList %>
									<ul class="site-health__values">
										<% loop $Values %><li>$Name: $Value</li><% end_loop %>
									</ul>
								<% else %>
									$Value
								<% end_if %>
							</td>
						</tr>
					<% end_loop %>
				</tbody>
			</table>
		</details>
	<% end_loop %>
</div>
