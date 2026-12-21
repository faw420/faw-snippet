import { useEffect, useState } from '@wordpress/element';
import { useParams } from 'react-router-dom';
import apiFetch from '@wordpress/api-fetch';

import { ToggleControl } from '@wordpress/components';


function SnippetEdit() {
	const { snippetId } = useParams();
	const [snippet, setSnippet] = useState()
	const [isLoading, setIsLoading] = useState(true);
	const [isSaving, setIsSaving] = useState(false);
	const handleSubmit = async (event) => {
		event.preventDefault();
		setIsSaving(true);
		try {
			await apiFetch({
				path: `/faw-snippet/v1/snippets/${snippetId}`,
				method: 'PATCH',
				data: {
					name: snippet.name,
					enabled: snippet.enabled
				}
			});

			console.log('Snippet updated!');

		} catch (error) {
			console.error('Failed to update snippet:', error);
		} finally {
			setIsSaving(false);
		}
	};
	useEffect(() => {
		const fetchSnippets = async () => {
			setIsLoading(true);
			try {
				const response = await apiFetch({
					path: `/faw-snippet/v1/snippets/${snippetId}`
				});
				setSnippet(response.snippet);
			} catch (error) {
				console.error('Failed to fetch snippet:', error);
			} finally {
				setIsLoading(false);
			}
		};

		fetchSnippets();
	},[snippetId]);

	return (isLoading
		? <h2>Loading...</h2>
		: <form onSubmit={handleSubmit}>
			<label>
				Snippet Name
				<input
					type="text"
					value={snippet.name}
					onChange={(event) => {
						setSnippet({
							...snippet,
							name: event.target.value
						});
					}}
				/>
			</label>
			<ToggleControl
				label="Enabled"
				checked={Boolean(Number(snippet.enabled))}
				onChange={(value) => {
					setSnippet({
						...snippet,
						enabled: value
					});
				}}
			/>


			<button type="submit" disabled={isSaving}>
				{isSaving ? 'Saving...' : 'Save Changes'}
			</button>
		</form>
	)
}


export default SnippetEdit;