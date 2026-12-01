/**
 * Parish Core Admin - Readings API
 */
(function (window) {
	'use strict';

	const {
		el,
		useState,
		useEffect,
		Panel,
		PanelBody,
		TextControl,
		Button,
		Notice,
		Flex,
		SelectControl,
		apiFetch,
		LoadingSpinner,
	} = window.ParishCoreAdmin;

	function ReadingsAPI() {
		const [status, setStatus] = useState(null);
		const [settings, setSettings] = useState({});
		const [loading, setLoading] = useState(true);
		const [saving, setSaving] = useState(false);
		const [fetching, setFetching] = useState({});
		const [notice, setNotice] = useState(null);
		const [schedules, setSchedules] = useState({});
		const [scheduleOptions, setScheduleOptions] = useState([]);
		const [apiKeyModified, setApiKeyModified] = useState(false);
		const [newApiKey, setNewApiKey] = useState('');
		const [savingSchedule, setSavingSchedule] = useState({});

		useEffect(function () {
			Promise.allSettled([
				apiFetch({ path: '/parish/v1/readings/status' }),
				apiFetch({ path: '/parish/v1/settings' }),
				apiFetch({ path: '/parish/v1/readings/schedules' }),
				apiFetch({ path: '/parish/v1/readings/schedule-options' }),
			])
				.then(function (results) {
					// Handle readings status
					if (results[0].status === 'fulfilled') {
						setStatus(results[0].value || { endpoints: {}, api_key_set: false });
					} else {
						console.error('Failed to load readings status:', results[0].reason);
						setStatus({ endpoints: {}, api_key_set: false });
					}

					// Handle settings
					if (results[1].status === 'fulfilled') {
						setSettings(results[1].value || {});
					} else {
						console.error('Failed to load settings:', results[1].reason);
						setSettings({});
					}

					// Handle schedules - extract the schedules property from the response
					if (results[2].status === 'fulfilled') {
						var scheduleData = results[2].value || {};
						// The API returns { schedules: {...}, endpoints: {...} }
						setSchedules(scheduleData.schedules || scheduleData || {});
					} else {
						console.error('Failed to load schedules:', results[2].reason);
						setSchedules({});
					}

					// Handle schedule options
					if (results[3].status === 'fulfilled') {
						setScheduleOptions(results[3].value || []);
					} else {
						console.error('Failed to load schedule options:', results[3].reason);
						setScheduleOptions([]);
					}

					setLoading(false);
				});
		}, []);

		const saveApiKey = function () {
			if (!apiKeyModified || !newApiKey) {
				setNotice({
					type: 'warning',
					message: 'Please enter a new API key to save.',
				});
				return;
			}
			setSaving(true);
			apiFetch({
				path: '/parish/v1/settings',
				method: 'POST',
				data: { readings_api_key: newApiKey },
			})
				.then(function () {
					setSaving(false);
					setApiKeyModified(false);
					setNewApiKey('');
					setNotice({
						type: 'success',
						message: 'API Key saved!',
					});
					apiFetch({ path: '/parish/v1/readings/status' })
						.then(function (s) {
							setStatus(s);
						});
				})
				.catch(function (err) {
					setSaving(false);
					setNotice({
						type: 'error',
						message: err.message,
					});
				});
		};

		const fetchEndpoint = function (ep) {
			setFetching(function (current) {
				return Object.assign({}, current, { [ep]: true });
			});
			apiFetch({
				path: '/parish/v1/readings/fetch',
				method: 'POST',
				data: { endpoint: ep },
			})
				.then(function (res) {
					setFetching(function (current) {
						return Object.assign({}, current, { [ep]: false });
					});
					setNotice({
						type: res.success ? 'success' : 'error',
						message: res.message,
					});
					return apiFetch({ path: '/parish/v1/readings/status' }).then(setStatus);
				})
				.catch(function (err) {
					setFetching(function (current) {
						return Object.assign({}, current, { [ep]: false });
					});
					setNotice({
						type: 'error',
						message: err.message,
					});
				});
		};

		const fetchAll = function () {
			setFetching({ all: true });
			apiFetch({
				path: '/parish/v1/readings/fetch',
				method: 'POST',
			})
				.then(function (res) {
					setFetching({});
					setNotice({
						type: res.success ? 'success' : 'error',
						message: res.message || (res.success ? 'All readings fetched!' : 'Some readings could not be fetched.'),
					});
					return apiFetch({
						path: '/parish/v1/readings/status',
					}).then(function (s) {
						setStatus(s);
					});
				})
				.catch(function () {
					setFetching({});
					setNotice({
						type: 'error',
						message: 'Failed to fetch readings',
					});
				});
		};

		const updateSchedule = function (endpoint, newSchedule) {
			var currentSchedule = schedules[endpoint] || {};
			var updatedSchedule = Object.assign({}, currentSchedule, { schedule: newSchedule });

			setSchedules(function (current) {
				return Object.assign({}, current, { [endpoint]: updatedSchedule });
			});
			setSavingSchedule(function (current) {
				return Object.assign({}, current, { [endpoint]: true });
			});

			apiFetch({
				path: '/parish/v1/readings/schedules/' + endpoint,
				method: 'PUT',
				data: updatedSchedule,
			})
				.then(function (res) {
					if (!res.success) throw new Error(res.message || 'Failed to save schedule.');
					setSavingSchedule(function (current) {
						return Object.assign({}, current, { [endpoint]: false });
					});
					setNotice({ type: 'success', message: 'Schedule saved automatically.' });
				})
				.catch(function (err) {
					setSavingSchedule(function (current) {
						return Object.assign({}, current, { [endpoint]: false });
					});
					setSchedules(function (current) {
						return Object.assign({}, current, { [endpoint]: currentSchedule });
					});
					setNotice({ type: 'error', message: err.message || 'Failed to save schedule.' });
				});
		};

		if (loading) return el(LoadingSpinner, { text: 'Loading...' });

		const endpoints =
			status && status.endpoints
				? Object.keys(status.endpoints).map(function (k) {
						return Object.assign({ key: k }, status.endpoints[k]);
				  })
				: [];

		const fetchableEndpoints = endpoints.filter(function (ep) {
			return ep.fetchable !== false;
		});
		const computedEndpoints = endpoints.filter(function (ep) {
			return ep.fetchable === false;
		});

		const hasApiKey = status && status.api_key_set;

		var defaultScheduleOptions = [
			{ label: 'Daily', value: 'daily_once' },
			{ label: 'Twice Daily', value: 'daily_twice' },
			{ label: 'Every 6 Hours', value: 'every_6_hours' },
			{ label: 'Every 4 Hours', value: 'every_4_hours' },
		];

		var selectOptions = scheduleOptions.length > 0
			? scheduleOptions.map(function (opt) {
				return { label: opt.label, value: opt.value };
			})
			: defaultScheduleOptions;

		return el(
			'div',
			{ className: 'parish-readings-page' },
			notice &&
				el(
					Notice,
					{
						status: notice.type,
						isDismissible: true,
						onRemove: function () {
							setNotice(null);
						},
					},
					notice.message
				),
			!hasApiKey &&
				el(
					Notice,
					{
						status: 'warning',
						isDismissible: false,
					},
					'No API key configured. Readings, liturgical calendars and rosary schedules require your Catholic Readings API key. Feast days remain available separately.'
				),
			el(
				Panel,
				null,
				el(
					PanelBody,
					{ title: 'API Configuration', initialOpen: true },
					el(TextControl, {
						label: 'Catholic Readings API Key',
						type: 'password',
						value: newApiKey,
						placeholder: settings.readings_api_key ? '••••••••••••' : 'Enter API key...',
						onChange: function (v) {
							setNewApiKey(v);
							setApiKeyModified(true);
						},
						help: status && status.api_key_set
							? 'API key is configured. Enter a new key to replace it.'
							: 'Enter your Catholic Readings API key for readings, liturgical calendars and rosary schedules.',
					}),
					el(
						Flex,
						{ gap: 2 },
						el(
							Button,
							{ isPrimary: true, isBusy: saving, onClick: saveApiKey },
							'Save API Key'
						),
						status &&
							status.api_key_set &&
							el(
								'span',
								{ className: 'api-status ok' },
								'API Key configured'
							)
					)
				),
				el(
					PanelBody,
					{ title: 'API Endpoints', initialOpen: true },
					el(
						'p',
						{ className: 'description' },
						'Readings are automatically fetched based on the schedule. Click Fetch to manually refresh. Schedule changes are saved automatically when you select a new option.'
					),
					fetchableEndpoints.length === 0 && el(
						'p',
						{ style: { padding: '20px', textAlign: 'center', color: '#666' } },
						status && status.error ? status.error : 'No endpoints available.'
					),
					fetchableEndpoints.length > 0 && el(
						'div',
						{ className: 'readings-endpoint-cards' },
						fetchableEndpoints.map(function (ep) {
							var requiresKey = ep.requires_key !== false;
							var canFetch = !requiresKey || status.api_key_set;
							var currentSchedule = schedules[ep.key] || {};
							var scheduleValue = currentSchedule.schedule || 'daily_once';

							return el(
								'div',
								{
									key: ep.key,
									className: 'readings-endpoint-card' + (!canFetch ? ' disabled' : ''),
								},
								el(
									'div',
									{ className: 'endpoint-card-header' },
									el(
										'div',
										{ className: 'endpoint-card-status' },
										el('span', {
											className: 'status-dot' + (canFetch ? ' active' : ' inactive'),
											title: canFetch
												? (requiresKey ? 'API key configured' : 'No API key required')
												: 'API key required',
										}),
										el('strong', null, ep.name),
										!requiresKey && el('span', { className: 'free-badge' }, 'Free')
									),
									el(
										Button,
										{
											isSecondary: true,
											isSmall: true,
											isBusy: fetching[ep.key],
											disabled: !canFetch || fetching[ep.key] || fetching.all,
											onClick: function () {
												fetchEndpoint(ep.key);
											},
										},
										'Fetch Now'
									)
								),
								el(
									'div',
									{ className: 'endpoint-card-body' },
									el(
										'div',
										{ className: 'endpoint-card-row' },
										el('span', { className: 'endpoint-label' }, 'Shortcode'),
										el('code', { className: 'endpoint-shortcode' }, ep.shortcode)
									),
									el(
										'div',
										{ className: 'endpoint-card-row' },
										el('span', { className: 'endpoint-label' }, 'Schedule'),
										el(
											'div',
											{ className: 'endpoint-schedule-select', style: { display: 'flex', alignItems: 'center', gap: '8px' } },
											el(SelectControl, {
												value: scheduleValue,
												options: selectOptions,
												onChange: function (val) {
													updateSchedule(ep.key, val);
												},
												disabled: savingSchedule[ep.key],
												__nextHasNoMarginBottom: true,
											}),
											savingSchedule[ep.key] && el('span', { className: 'schedule-saving-indicator', style: { color: '#007cba', fontSize: '12px' } }, 'Saving...')
										)
									),
									el(
										'div',
										{ className: 'endpoint-card-row' },
										el('span', { className: 'endpoint-label' }, 'Last Successful Fetch'),
										el('span', { className: 'endpoint-date' }, ep.last_fetch || 'Never')
									),
									ep.last_attempt && el(
										'div',
										{ className: 'endpoint-card-row' },
										el('span', { className: 'endpoint-label' }, 'Last Attempt'),
										el('span', { className: 'endpoint-date' }, ep.last_attempt)
									),
									ep.is_stale && el('p', { className: 'description' }, 'Refresh overdue. Showing the last saved content where available.'),
									ep.last_error && el('p', { role: 'status', style: { color: '#b32d2e' } }, ep.last_error)
								)
							);
						})
					),
					el(
						'div',
						{ className: 'readings-actions', style: { marginTop: '20px', paddingTop: '16px', borderTop: '1px solid #ddd' } },
						el(
							Button,
							{
								isPrimary: true,
								isBusy: fetching.all,
								disabled: Object.values(fetching).some(Boolean),
								onClick: fetchAll,
							},
							'Fetch All Readings'
						)
					)
				),
				computedEndpoints.length > 0 && el(
					PanelBody,
					{ title: 'Additional Shortcodes', initialOpen: false },
					el(
						'p',
						{ className: 'description' },
						'These shortcodes use data from the API endpoints above.'
					),
					el(
						'div',
						{ className: 'computed-shortcodes-list' },
						computedEndpoints.map(function (ep) {
							return el(
								'div',
								{ key: ep.key, className: 'computed-shortcode-item' },
								el('code', null, ep.shortcode),
								el('span', null, ep.name)
							);
						})
					)
				)
			)
		);
	}

	window.ParishCoreAdmin = window.ParishCoreAdmin || {};
	Object.assign(window.ParishCoreAdmin, {
		ReadingsAPI,
	});
})(window);
